<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Push;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The key that shows push services that a notification really comes from this site (VAPID, RFC 8292).
 *
 * It is made when it is first needed and isn't in the backup. With a new one, each device
 * registers again the next time somebody opens the site on it, see assets/push.js.
 */
final readonly class SiteKey
{
    public function __construct(
        #[Autowire('%app.data_dir%/push.pem')]
        private string $path,
    ) {
    }

    /** As browsers want it: the point on the curve, in base64 for addresses. */
    public function public(): string
    {
        $key = openssl_pkey_get_private($this->private());
        $details = false === $key ? false : openssl_pkey_get_details($key);
        $curve = false === $details ? null : ($details['ec'] ?? null);
        if (!\is_array($curve) || !\is_string($curve['x'] ?? null) || !\is_string($curve['y'] ?? null)) {
            throw new \RuntimeException(\sprintf('The key in %s can\'t be read.', $this->path));
        }
        $point = "\x04".str_pad($curve['x'], 32, "\0", \STR_PAD_LEFT).str_pad($curve['y'], 32, "\0", \STR_PAD_LEFT);

        return rtrim(strtr(base64_encode($point), '+/', '-_'), '=');
    }

    /** @return string in PEM */
    public function private(): string
    {
        if (!is_file($this->path)) {
            $this->make();
        }

        return file_get_contents($this->path) ?: throw new \RuntimeException(\sprintf('%s can\'t be read.', $this->path));
    }

    private function make(): void
    {
        $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if (false === $key || !openssl_pkey_export($key, $pem) || !\is_string($pem)) {
            throw new \RuntimeException('No key could be made for notifications.');
        }
        $new = tempnam(\dirname($this->path), 'push') ?: throw new \RuntimeException(\sprintf('%s can\'t be written.', $this->path));
        try {
            file_put_contents($new, $pem);
            chmod($new, 0o600);
            // Unlike rename(), this never replaces a key that another process has made in the meantime.
            @link($new, $this->path);
        } finally {
            unlink($new);
        }
    }
}
