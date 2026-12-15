<?php

namespace Drupal\wire;

use Drupal\Core\File\FileExists;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile as SymfonyUploadedFile;
use Symfony\Component\Mime\FileinfoMimeTypeGuesser;
use Symfony\Component\Mime\MimeTypes;

class TemporaryUploadedFile extends SymfonyUploadedFile {

  /**
   * Seconds per step of the preview "expires" value.
   *
   * Preview URLs made in the same step are identical, so the browser cache
   * keeps the preview between Wire requests.
   */
  protected const PREVIEW_EXPIRES_STEP = 600;

  protected string $path;

  public function __construct($path) {
    $this->path = FileUploadConfiguration::path($path);

    $tmpFile = \tmpfile();
    parent::__construct(\stream_get_meta_data($tmpFile)['uri'], $this->path);
  }

  public function getPath(): string {
    return $this->path;
  }

  public function isValid(): bool {
    return TRUE;
  }

  public function store($destination = NULL, $filename = NULL, $replace = FileExists::Rename) {
    $fileSystem = \Drupal::service('file_system');
    if (!$destination) {
      $destination = \Drupal::config('system.file')->get('default_scheme') . '://wire';
      @$fileSystem->mkdir($destination, NULL, TRUE);
    }

    $newPath = $destination . '/' . ($filename ?? $this->getFilename());

    return $fileSystem->move($this->path, $newPath, $replace);
  }

  public function getMimeType(): string {
    $mimeType = \Drupal::service('file.mime_type.guesser')->guessMimeType($this->path) ?: 'text/plain';
    return $mimeType === 'image/svg' ? 'image/svg+xml' : $mimeType;
  }

  public function getFilename(): string {
    return $this->getName($this->path);
  }

  public function getClientOriginalName(): string {
    return $this->extractOriginalNameFromFilePath($this->path);
  }

  public function temporaryUrl():string {

    if (!$this->isPreviewable()) {
      // @todo: Throw an exception?(when we have a proper validation handler)
      return '';
    }

    $filename = $this->getFilename();
    // Round up to the end of the current step: the URL is valid for at least
    // the preview time and at most the preview time plus one step.
    $now = \Drupal::time()->getCurrentTime();
    $expires = (\intdiv($now, static::PREVIEW_EXPIRES_STEP) + 1) * static::PREVIEW_EXPIRES_STEP
      + FileUploadConfiguration::previewTime() * 60;

    return Url::fromRoute('wire.preview-file', ['filename' => $filename], [
      'query' => [
        'expires' => $expires,
        'signature' => (new FileUploadSignature())->generate(
          FileUploadSignature::previewSubject($filename),
          $expires
        ),
      ],
    ])->toString();
  }

  public function isPreviewable(): bool {
    return FileUploadConfiguration::isPreviewable($this->getFilename());
  }

  public function delete() {
    return \Drupal::service('file_system')->delete($this->path);
  }

  public static function generateHashNameWithOriginalNameEmbedded($file): string {
    $hash = \str()->random(30);
    $meta = \str('-meta' . \base64_encode($file->getClientOriginalName()) . '-')->replace('/', '_');
    $extension = '.' . static::safeExtension($file);

    return $hash . $meta . $extension;
  }

  /**
   * Returns the extension for the stored file.
   *
   * The extension comes from the file content, not from the client. Only
   * previewable types keep their extension. All other files get "bin", so the
   * preview route and the web server never serve them as HTML or SVG.
   */
  public static function safeExtension(File $file): string {
    $guesser = new FileinfoMimeTypeGuesser();
    if (!$guesser->isGuesserSupported()) {
      return 'bin';
    }

    $mimeType = $guesser->guessMimeType($file->getPathname());
    $extension = $mimeType ? ((new MimeTypes())->getExtensions($mimeType)[0] ?? NULL) : NULL;

    return \in_array($extension, FileUploadConfiguration::previewableExtensions(), TRUE) ? $extension : 'bin';
  }

  public function extractOriginalNameFromFilePath($path): false|string {
    return \base64_decode(\head(\explode('-', \last(\explode('-meta', \str($path)->replace('_', '/'))))));
  }

  public static function createFromWire($filePath) {
    return new static($filePath);
  }

  public static function canUnserialize($subject) {
    if (\is_string($subject)) {
      return (string) \str($subject)->startsWith(['wire-file:', 'wire-files:']);
    }

    if (\is_array($subject)) {
      return \collect($subject)->contains(function ($value) {
        return static::canUnserialize($value);
      });
    }

    return FALSE;
  }

  public static function unserializeFromWireRequest($subject) {
    if (\is_string($subject)) {
      if (\str($subject)->startsWith('wire-file:')) {
        return static::createFromWire(\str($subject)->after('wire-file:'));
      }

      if (\str($subject)->startsWith('wire-files:')) {
        $paths = \json_decode(\str($subject)->after('wire-files:'), TRUE);

        return \collect($paths)->map(function ($path) {
          return static::createFromWire($path);
        })->toArray();
      }
    }

    if (\is_array($subject)) {
      foreach ($subject as $key => $value) {
        $subject[$key] = static::unserializeFromWireRequest($value);
      }
    }

    return $subject;
  }

  public function serializeForWireResponse(): string {
    return 'wire-file:' . $this->getFilename();
  }

  public static function serializeMultipleForWireResponse($files): string {
    return 'wire-files:' . \json_encode(\collect($files)->map->getFilename());
  }

}
