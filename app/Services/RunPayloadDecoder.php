<?php

namespace App\Services;

use App\Settings\ReplaySettings;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * What the game sends at the end of a run, read (App\Services\RunOutcome::finish gets it decoded):
 * le client génère une clé AES
 * il chiffre le message (= score, timestamp, replay) avec cette clé
 * il envoie au serveur :
 * le message chiffré avec AES
 * la clé AES chiffrée avec la public key du serveur
 * la signature du message avec la clé AES
 *
 * le back :
 * déchiffre la clé AES grace à sa clé privée
 * déchiffre le message chiffré AES
 * vérifie la signature
 */
class RunPayloadDecoder
{
    private string $publicKey;

    private string $privateKey;

    public function __construct($config)
    {
        $this->publicKey = file_get_contents(data_get($config, 'public_key_path'));
        $this->privateKey = file_get_contents(data_get($config, 'private_key_path'));
    }

    public function getPublicKey(): string
    {
        return $this->publicKey;
    }

    /**
     * Throws for a payload the server can't read (bad signature, old key, invalid data).
     *
     * @return array{run_id: string, score: int, timestamp: int, replay: ?string, data?: ?array, ac?: ?int}
     */
    public function decode(string $payload, string $key, string $sign): array
    {
        $aesKey = $this->getAesKeyFromEncrypted($key);
        $decryptedPayload = $this->getDecryptedPayload($payload, $aesKey);

        // Check signature
        $expectedSign = base64_encode(hash_hmac('sha256', $decryptedPayload, $aesKey, true));

        if (!hash_equals($expectedSign, $sign)) {
            throw new \Exception('Signature invalide.');
        }

        $json = json_decode($decryptedPayload, true);

        // Validate json from Laravel Validator
        $validator = Validator::make($json, [
            'run_id' => 'required|exists:runs,id',
            'score' => 'required|integer|min:0',
            'timestamp' => 'required|integer',
            // (base64 of the deflated replay, App\Support\ReplayHeader)
            'replay' => 'nullable|string|max:'.app(ReplaySettings::class)->max_length,
            'data' => 'nullable|array',
            'ac' => 'nullable|integer|min:0|max:1000000',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $validator->validated();
    }

    private function getAesKeyFromEncrypted(string $key): string
    {
        // Decrypt AES key with server's private key
        $privateKey = openssl_pkey_get_private($this->privateKey);
        if (!$privateKey) {
            throw new \Exception('Impossible de charger la clé privée du serveur.');
        }

        $decryptedAesKey = null;
        $decodeResult = openssl_private_decrypt(base64_decode($key), $decryptedAesKey, $privateKey);

        if (!$decodeResult || !$decryptedAesKey) {
            throw new \Exception('Échec du déchiffrement de la clé AES.');
        }

        $saveDecrypted = base64_encode($decryptedAesKey);
        $decryptedAesKey = base64_decode($decryptedAesKey, true);
        if ($decryptedAesKey === false) {
            throw new \Exception("Clé AES invalide : base64 incorrect: $saveDecrypted");
        }

        // Check that the decrypted AES key is a binary chain of 16, 24 or 32 bytes (AES-128, 192, 256)
        $aesKeyLength = strlen($decryptedAesKey);
        if (!in_array($aesKeyLength, [16, 24, 32])) {
            throw new \Exception("Clé AES invalide : longueur incorrecte ($aesKeyLength octets).");
        }

        return $decryptedAesKey;
    }

    private function getDecryptedPayload(string $payload, string $aesKey): string
    {
        $aesKeyLength = strlen($aesKey);

        $algo = match ($aesKeyLength) {
            16 => 'aes-128-ctr',
            24 => 'aes-192-ctr',
            32 => 'aes-256-ctr',
            default => throw new \Exception("Clé AES invalide : longueur incorrecte ($aesKeyLength octets)."),
        };

        // Decrypt payload
        $ivLength = openssl_cipher_iv_length($algo);
        $payloadRaw = base64_decode($payload, true);

        if ($payloadRaw === false) {
            throw new \Exception("Le payload n'est pas un base64 valide.");
        }
        if (strlen($payloadRaw) < $ivLength) {
            throw new \Exception('Payload trop court pour contenir un IV.');
        }

        $iv = substr($payloadRaw, 0, $ivLength);
        $cipherText = substr($payloadRaw, $ivLength);

        $decryptedPayload = openssl_decrypt($cipherText, $algo, $aesKey, OPENSSL_RAW_DATA, $iv);

        if ($decryptedPayload === false) {
            throw new \Exception('Échec du déchiffrement du payload.');
        }

        return $decryptedPayload;
    }
}
