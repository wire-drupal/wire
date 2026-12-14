<?php

namespace Drupal\wire;

use Drupal\Core\Site\Settings;

class FileUploadConfiguration {

  public static function path($path = '') {
    $directory = static::directory();
    $path = static::normalizeRelativePath($path);

    return $directory . ($path ? DIRECTORY_SEPARATOR : '') . $path;
  }

  public static function directory() {
    return DIRECTORY_SEPARATOR .
      static::normalizeRelativePath(
        \Drupal::service('file_system')->getTempDirectory() .
        DIRECTORY_SEPARATOR .
        'wire-file'
      );
  }

  /**
   * Normalize relative directories in a path.
   *
   * Taken from \League\Flysystem\Util
   *
   * @param string $path
   *
   * @return string
   * @throws \Exception
   */
  public static function normalizeRelativePath(string $path): string {
    $path = \str_replace('\\', '/', $path);
    $path = static::removeFunkyWhiteSpace($path);
    $parts = [];

    foreach (\explode('/', $path) as $part) {
      switch ($part) {
        case '':
        case '.':
          break;

        case '..':
          if (empty($parts)) {
            throw new \Exception(
              'Path is outside of the defined root, path: [' . $path . ']'
            );
          }
          \array_pop($parts);
          break;

        default:
          $parts[] = $part;
          break;
      }
    }

    return \implode('/', $parts);
  }

  /**
   * Rejects unprintable characters and invalid unicode characters.
   *
   * @param string $path
   *
   * @return string $path
   * @throws \Exception
   */
  protected static function removeFunkyWhiteSpace($path): string {
    if (\preg_match('#\p{C}+#u', $path)) {
      throw new \Exception($path);
    }

    return $path;
  }

  /**
   * Minutes the signed upload URL stays valid.
   */
  public static function maxUploadTime(): int {
    return (int) static::setting('max_upload_time', 5);
  }

  /**
   * Maximum size of one file, in bytes.
   */
  public static function maxFileSize(): int {
    return (int) static::setting('max_file_size', 12 * 1024 * 1024);
  }

  /**
   * Maximum number of files in one upload request.
   */
  public static function maxFiles(): int {
    return (int) static::setting('max_files', 20);
  }

  /**
   * Allowed file extensions, in lower case. An empty list allows all.
   */
  public static function allowedExtensions(): array {
    return \array_map('strtolower', (array) static::setting('allowed_extensions', []));
  }

  /**
   * Maximum number of upload requests per minute from one IP address.
   */
  public static function maxUploadsPerMinute(): int {
    return (int) static::setting('max_uploads_per_minute', 60);
  }

  /**
   * Minutes a signed preview URL stays valid.
   */
  public static function previewTime(): int {
    return 30;
  }

  /**
   * File extensions that the preview route serves.
   *
   * SVG is not in the list: a browser runs scripts inside an SVG file.
   */
  public static function previewableExtensions(): array {
    return [
      'png', 'gif', 'bmp', 'jpg', 'jpeg', 'webp',
      'wav', 'mp3', 'm4a', 'mpga', 'wma',
      'mp4', 'mov', 'avi', 'wmv',
    ];
  }

  public static function isPreviewable(string $filename): bool {
    $extension = \strtolower(\pathinfo($filename, PATHINFO_EXTENSION));
    return \in_array($extension, static::previewableExtensions(), TRUE);
  }

  /**
   * Deletes temporary uploads that are older than 24 hours.
   */
  public static function cleanupOldUploads(int $now): void {
    $directory = static::directory();
    if (!\is_dir($directory)) {
      return;
    }

    $threshold = $now - 24 * 60 * 60;
    foreach (new \DirectoryIterator($directory) as $file) {
      if ($file->isFile() && $file->getMTime() < $threshold) {
        @\unlink($file->getPathname());
      }
    }
  }

  /**
   * Reads one key of $settings['wire_file_upload'] in settings.php.
   */
  protected static function setting(string $key, mixed $default): mixed {
    return Settings::get('wire_file_upload', [])[$key] ?? $default;
  }

}
