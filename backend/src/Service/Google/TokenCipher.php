<?php

namespace App\Service\Google;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Encrypts the Google OAuth tokens before they go to the database (libsodium secretbox:
 * XSalsa20-Poly1305, authenticated). The key is derived from APP_SECRET, so a leaked SQL dump
 * alone is useless. If APP_SECRET changes, decrypt() fails and the student simply reconnects.
 */
final class TokenCipher
{
    private string $key;

    public function __construct(#[Autowire('%kernel.secret%')] string $appSecret)
    {
        $this->key = sodium_crypto_generichash('studyconnect-google-tokens|' . $appSecret, '', \SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    public function encrypt(string $plain): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $this->key));
    }

    /** @throws GoogleAuthRevokedException when the value cannot be decrypted (other key, tampered value) */
    public function decrypt(string $encrypted): string
    {
        $raw = base64_decode($encrypted, true);
        if ($raw === false || \strlen($raw) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new GoogleAuthRevokedException('Jeton Google illisible.');
        }

        $plain = sodium_crypto_secretbox_open(
            substr($raw, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key,
        );
        if ($plain === false) {
            throw new GoogleAuthRevokedException('Jeton Google illisible.');
        }

        return $plain;
    }
}
