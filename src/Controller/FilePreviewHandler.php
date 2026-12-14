<?php

namespace Drupal\wire\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\wire\FileUploadConfiguration;
use Drupal\wire\FileUploadSignature;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mime\MimeTypeGuesserInterface;

class FilePreviewHandler implements ContainerInjectionInterface {

  use CanPretendToBeAFile;

  public function __construct(
    protected MimeTypeGuesserInterface $mimeTypeGuesser,
    protected RequestStack $requestStack,
    protected TimeInterface $time
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('file.mime_type.guesser'),
      $container->get('request_stack'),
      $container->get('datetime.time')
    );
  }

  public function handle($filename) {
    $request = $this->requestStack->getCurrentRequest();

    $signatureIsValid = (new FileUploadSignature())->check(
      FileUploadSignature::previewSubject($filename),
      $request->query->get('signature'),
      $request->query->get('expires'),
      $this->time->getCurrentTime()
    );
    if (!$signatureIsValid || !FileUploadConfiguration::isPreviewable($filename)) {
      throw new AccessDeniedHttpException();
    }

    $filePath = FileUploadConfiguration::path($filename);
    if (!\is_file($filePath)) {
      throw new NotFoundHttpException();
    }

    $response = $this->pretendResponseIsFile(
      $filePath,
      $this->mimeTypeGuesser->guessMimeType($filePath)
    );

    // Uploads are private and the signed URL expires: no shared or long cache.
    $maxAge = FileUploadConfiguration::previewTime() * 60;
    $response->headers->set('Cache-Control', "private, max-age=$maxAge");
    $response->setExpires(new \DateTimeImmutable('@' . ($this->time->getCurrentTime() + $maxAge)));

    return $response;
  }

}
