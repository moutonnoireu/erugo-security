<?php

namespace Tests\Feature;

use App\Models\File;
use App\Models\Setting;
use App\Models\Share;
use App\Models\UploadSession;
use App\Models\User;
use App\Services\SettingsService;
use App\Services\StorageEncryption;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * An encrypted file taken from the storage volume or a backup, uploaded
 * again, must come back as the bytes that were uploaded, never decrypted.
 */
class CiphertextReuploadTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const SECRET = 'confidential content';

    private User $user;
    private array $created = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.storage_encryption_key' => base64_encode(str_repeat("\x42", 32))]);
        Setting::where('key', 'emails_share_downloaded_enabled')->update(['value' => 'false']);
        app(SettingsService::class)->clearCache();

        // an id no real install has, as share files are stored under it
        $this->user = User::factory()->create();
        $this->user->forceFill(['id' => random_int(900000000, 999999999), 'admin' => false, 'active' => true, 'is_guest' => false])->save();
    }

    protected function tearDown(): void
    {
        foreach ($this->created as $path) {
            @unlink($path);
        }
        $this->deleteTree(storage_path('app/shares/' . $this->user->id));
        parent::tearDown();
    }

    private function deleteTree(string $path): void
    {
        if (is_file($path)) {
            unlink($path);
        } elseif (is_dir($path)) {
            foreach (array_diff(scandir($path), ['.', '..']) as $item) {
                $this->deleteTree($path . '/' . $item);
            }
            rmdir($path);
        }
    }

    private function stolenCiphertext(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'erugo');
        $this->created[] = $path;
        file_put_contents($path, self::SECRET);
        app(StorageEncryption::class)->encryptFile($path);

        return file_get_contents($path);
    }

    private function upload(array $contents)
    {
        @mkdir(storage_path('app/uploads'), 0755, true);
        $ids = [];
        foreach ($contents as $i => $content) {
            $uploadId = bin2hex(random_bytes(8));
            $path = storage_path('app/uploads/' . $uploadId);
            file_put_contents($path, $content);
            $this->created[] = $path;

            $file = File::forceCreate(['name' => "file{$i}.bin", 'original_name' => "file{$i}.bin", 'type' => 'application/octet-stream', 'size' => strlen($content), 'temp_path' => 'uploads/' . $uploadId]);
            UploadSession::create(['upload_id' => $uploadId, 'user_id' => $this->user->id, 'filename' => "file{$i}.bin", 'filesize' => strlen($content), 'filetype' => 'application/octet-stream', 'total_chunks' => 1, 'status' => 'complete', 'file_id' => $file->id]);
            $ids[] = $uploadId;
        }

        return $this->withToken(Auth::guard('api')->login($this->user))->postJson('/api/uploads/create-share-from-uploads', [
            'upload_id' => $ids[0],
            'uploadIds' => $ids,
            'name' => 'reupload',
            'expiry_date' => now()->addDay()->toIso8601String(),
        ]);
    }

    private function download(): string
    {
        $share = Share::where('user_id', $this->user->id)->firstOrFail();

        return $this->get('/api/shares/' . $share->long_id . '/download')->assertOk()->streamedContent();
    }

    public function test_a_reuploaded_ciphertext_is_not_decrypted(): void
    {
        $ciphertext = $this->stolenCiphertext();

        $this->upload([$ciphertext])->assertSuccessful();

        $this->assertSame($ciphertext, $this->download());
    }

    public function test_decrypt_files_does_not_expose_it(): void
    {
        $ciphertext = $this->stolenCiphertext();
        $this->upload([$ciphertext])->assertSuccessful();

        $this->artisan('decrypt-files');

        $this->assertSame($ciphertext, $this->download());
    }

    public function test_it_is_refused_without_a_key(): void
    {
        $ciphertext = $this->stolenCiphertext();
        config(['app.storage_encryption_key' => null]);
        $this->app->forgetInstance(StorageEncryption::class);

        $this->upload([$ciphertext])->assertStatus(422);

        $this->assertSame(0, Share::where('user_id', $this->user->id)->count());
    }

    public function test_it_comes_back_as_uploaded_from_a_multi_file_share(): void
    {
        $ciphertext = $this->stolenCiphertext();
        $this->upload([$ciphertext, 'other'])->assertSuccessful();
        $share = Share::where('user_id', $this->user->id)->firstOrFail();

        $content = $this->get('/api/shares/' . $share->long_id . '/download/file/file0.bin')->assertOk()->streamedContent();

        $this->assertSame($ciphertext, $content);
    }
}
