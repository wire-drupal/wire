<?php

namespace Drupal\wire\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\wire\FileUploadConfiguration;
use Drupal\wire\FileUploadSignature;
use Drupal\wire\TemporaryUploadedFile;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

class FileUploadHandler implements ContainerInjectionInterface {

  public function __construct(
    protected RequestStack $requestStack,
    protected TimeInterface $time,
    protected AccountInterface $currentUser,
    protected FloodInterface $flood
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('request_stack'),
      $container->get('datetime.time'),
      $container->get('current_user'),
      $container->get('flood')
    );
  }

  public function handle() {
    $request = $this->requestStack->getCurrentRequest();

    // Count every request, also the ones with a wrong signature.
    $maxUploadsPerMinute = FileUploadConfiguration::maxUploadsPerMinute();
    if (!$this->flood->isAllowed('wire.file_upload', $maxUploadsPerMinute, 60)) {
      throw new TooManyRequestsHttpException(60, 'Too many uploads');
    }
    $this->flood->register('wire.file_upload', 60);

    // The signature is valid only for the user who started the upload.
    $signatureIsValid = (new FileUploadSignature())->check(
      FileUploadSignature::uploadSubject($this->currentUser->id()),
      $request->query->get('signature'),
      $request->query->get('expires'),
      $this->time->getCurrentTime()
    );
    if (!$signatureIsValid) {
      throw new AccessDeniedHttpException('Invalid or expired upload URL');
    }

    $files = $request->files->all()['files'] ?? [];
    $files = \is_array($files) ? $files : [$files];

    // The keys and messages follow the format that uploadErrored() reads.
    $errors = $this->validate($files);
    if ($errors) {
      return new JsonResponse(['errors' => $errors], 422);
    }

    $filePaths = \collect($files)->map(function (UploadedFile $file) {
      $filename = TemporaryUploadedFile::generateHashNameWithOriginalNameEmbedded($file);
      $file->move(FileUploadConfiguration::directory(), $filename);
      return $filename;
    });

    return new JsonResponse(['paths' => $filePaths]);
  }

  /**
   * Returns the validation errors, keyed by "files" or "files.<index>".
   */
  protected function validate(array $files): array {
    // PHP drops all files when the request body is larger than post_max_size.
    if (!$files) {
      return ['files.0' => 'The files.0 failed to upload.'];
    }

    $maxFiles = FileUploadConfiguration::maxFiles();
    if (\count($files) > $maxFiles) {
      return ['files' => "The files must not have more than {$maxFiles} items."];
    }

    $maxFileSize = FileUploadConfiguration::maxFileSize();
    $allowedExtensions = FileUploadConfiguration::allowedExtensions();
    $errors = [];

    foreach (\array_values($files) as $index => $file) {
      $key = "files.{$index}";

      if (!$file instanceof UploadedFile || !$file->isValid()) {
        $errors[$key] = "The {$key} failed to upload.";
      }
      elseif ($file->getSize() > $maxFileSize) {
        $kilobytes = \intdiv($maxFileSize, 1024);
        $errors[$key] = "The {$key} must not be greater than {$kilobytes} kilobytes.";
      }
      elseif (
        $allowedExtensions
        && !\in_array(\strtolower($file->getClientOriginalExtension()), $allowedExtensions, TRUE)
      ) {
        $errors[$key] = "The {$key} must be a file of type: " . \implode(', ', $allowedExtensions) . '.';
      }
    }

    return $errors;
  }

}
