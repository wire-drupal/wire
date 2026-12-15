<?php

namespace Drupal\wire;

use Drupal\Core\Site\Settings;

/**
 * Signs the upload and preview URLs, so only URLs that Wire generated work.
 *
 * The subject ties a signature to one use, for example "upload:<user id>" or
 * "preview:<file name>".
 */
class FileUploadSignature {

  public function generate(string $subject, int $expires): string {
    return \hash_hmac('sha256', \json_encode([$subject, $expires]), $this->key());
  }

  public function check(string $subject, mixed $signature, mixed $expires, int $now): bool {
    if (!\is_string($signature) || $signature === '' || !\is_numeric($expires)) {
      return FALSE;
    }

    if ((int) $expires < $now) {
      return FALSE;
    }

    return \hash_equals($this->generate($subject, (int) $expires), $signature);
  }

  /**
   * The HMAC key. The prefix keeps it apart from other uses of the hash salt.
   */
  protected function key(): string {
    return 'wire-file-upload:' . Settings::getHashSalt();
  }

  public static function uploadSubject(int|string $userId): string {
    return 'upload:' . $userId;
  }

  public static function previewSubject(string $filename): string {
    return 'preview:' . $filename;
  }

}
