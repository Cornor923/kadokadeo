<?php

namespace Tests\Feature;

use App\Models\Run;
use App\Services\RunPayloadDecoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// what the game sends at the end of a run, encrypted like KadoEndRun: AES-CTR payload, AES key encrypted with the RSA
// public key of the server, HMAC of the payload with the AES key
class RunPayloadDecoderTest extends TestCase
{
    use RefreshDatabase;

    private function encrypt(array $request, int $keyBytes = 16, ?string $sign = null): array
    {
        $json = json_encode($request);
        $aesKey = random_bytes($keyBytes);
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($json, 'aes-'.($keyBytes * 8).'-ctr', $aesKey, OPENSSL_RAW_DATA, $iv);
        openssl_public_encrypt(base64_encode($aesKey), $encryptedKey, app(RunPayloadDecoder::class)->getPublicKey());

        return [base64_encode($iv.$cipher), base64_encode($encryptedKey), $sign ?? base64_encode(hash_hmac('sha256', $json, $aesKey, true))];
    }

    public function test_a_payload_of_the_game_is_read_with_each_size_of_key(): void
    {
        $run = Run::factory()->create();
        $sent = ['run_id' => $run->id, 'score' => 1200, 'timestamp' => 1700000000, 'replay' => null, 'data' => ['lines' => 3], 'ac' => 0];

        foreach ([16, 24, 32] as $bytes) {
            $this->assertSame($sent, app(RunPayloadDecoder::class)->decode(...$this->encrypt($sent, $bytes)));
        }
    }

    public function test_a_forged_or_invalid_payload_is_refused(): void
    {
        $run = Run::factory()->create();
        $sent = ['run_id' => $run->id, 'score' => 1200, 'timestamp' => 1700000000];
        $decoder = app(RunPayloadDecoder::class);

        $refused = function (array $args) use ($decoder) {
            try {
                $decoder->decode(...$args);
            } catch (\Throwable) {
                return true;
            }

            return false;
        };
        $this->assertTrue($refused($this->encrypt($sent, sign: base64_encode('forged'))));
        // (an AES key of 8 bytes)
        openssl_public_encrypt(base64_encode(random_bytes(8)), $shortKey, $decoder->getPublicKey());
        $this->assertTrue($refused([$this->encrypt($sent)[0], base64_encode($shortKey), base64_encode('sign')]));
        $this->assertTrue($refused($this->encrypt([...$sent, 'score' => -1])));
        $this->assertTrue($refused($this->encrypt([...$sent, 'run_id' => 'unknown'])));
        $this->assertFalse($refused($this->encrypt($sent)));
    }
}
