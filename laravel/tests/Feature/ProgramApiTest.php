<?php

namespace Tests\Feature;

use App\Models\Program;
use App\Models\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProgramApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_cors_preflight_allows_the_configured_frontend_origin(): void
    {
        $response = $this->call('OPTIONS', '/api/programs', [], [], [], [
            'HTTP_ORIGIN' => 'http://localhost:3000',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,content-type,accept',
        ]);

        $response->assertNoContent();
        $response->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000');
        $this->assertStringContainsString(
            'POST',
            (string) $response->headers->get('Access-Control-Allow-Methods'),
        );
    }

    public function test_cors_does_not_allow_an_unconfigured_frontend_origin(): void
    {
        $this->getJson('/api/programs', ['Origin' => 'http://localhost:4200'])
            ->assertUnauthorized()
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000');
    }

    public function test_user_can_login_and_receive_a_jwt_token(): void
    {
        $user = User::factory()->create(['password' => 'correct-password']);

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'correct-password',
        ])
            ->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonStructure(['access_token']);

        $token = $response->json('access_token');
        $payload = JWT::decode($token, new Key($this->jwtSecret(), 'HS256'));

        $this->assertSame($user->id, $payload->sub);

        $this->withToken($token)
            ->getJson('/api/programs')
            ->assertOk();

        $this->withToken($token)
            ->postJson('/api/logout')
            ->assertOk();

        $this->withToken('invalid-token')
            ->getJson('/api/programs')
            ->assertUnauthorized();
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        $user = User::factory()->create(['password' => 'correct-password']);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertUnauthorized();
    }

    public function test_program_api_requires_authentication(): void
    {
        $this->getJson('/api/programs')->assertUnauthorized();
    }

    public function test_authenticated_user_can_list_and_show_programs(): void
    {
        $this->withToken($this->jwtForUser(User::factory()->create()));

        $program = Program::create([
            'nama' => 'Pendidikan',
            'deskripsi' => 'Program pendidikan.',
        ]);

        $this->getJson('/api/programs')
            ->assertOk()
            ->assertJsonPath('data.0.id', $program->id)
            ->assertJsonPath('data.0.nama', 'Pendidikan');

        $this->getJson('/api/programs/'.$program->id)
            ->assertOk()
            ->assertJsonPath('data.deskripsi', 'Program pendidikan.');
    }

    public function test_authenticated_user_can_create_update_and_delete_programs(): void
    {
        $this->withToken($this->jwtForUser(User::factory()->create()));

        $this->postJson('/api/programs', [
            'nama' => 'Kesehatan',
            'deskripsi' => 'Program layanan kesehatan.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.nama', 'Kesehatan');

        $program = Program::query()->where('nama', 'Kesehatan')->firstOrFail();

        $this->putJson('/api/programs/'.$program->id, [
            'nama' => 'Kesehatan Terpadu',
            'deskripsi' => 'Program kesehatan terpadu.',
        ])
            ->assertOk()
            ->assertJsonPath('data.nama', 'Kesehatan Terpadu');

        $this->patchJson('/api/programs/'.$program->id, [
            'deskripsi' => 'Program kesehatan terpadu yang diperbarui.',
        ])
            ->assertOk()
            ->assertJsonPath('data.nama', 'Kesehatan Terpadu')
            ->assertJsonPath('data.deskripsi', 'Program kesehatan terpadu yang diperbarui.');

        $this->deleteJson('/api/programs/'.$program->id)
            ->assertOk()
            ->assertJsonPath('message', 'Program berhasil dihapus.');

        $this->assertDatabaseMissing('programs', ['id' => $program->id]);
    }

    public function test_program_validation_rejects_missing_fields_and_long_names(): void
    {
        $this->withToken($this->jwtForUser(User::factory()->create()));

        $this->postJson('/api/programs', [
            'nama' => str_repeat('a', 101),
            'deskripsi' => '',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nama', 'deskripsi']);
    }

    public function test_authenticated_user_can_upload_and_replace_a_program_image(): void
    {
        Storage::fake('public');
        $this->withToken($this->jwtForUser(User::factory()->create()));

        $created = $this->post('/api/programs', [
            'nama' => 'Program dengan Gambar',
            'deskripsi' => 'Deskripsi program.',
            'image' => UploadedFile::fake()->create('program.jpg', 10),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.nama', 'Program dengan Gambar');

        $imagePath = $created->json('data.image');
        $this->assertIsString($imagePath);
        $this->assertStringStartsWith('programs/', $imagePath);
        $this->assertStringEndsWith($imagePath, $created->json('data.image_url'));
        Storage::disk('public')->assertExists($imagePath);

        $program = Program::query()->where('nama', 'Program dengan Gambar')->firstOrFail();
        $this->getJson('/api/programs')
            ->assertOk()
            ->assertJsonPath('data.0.image_url', $created->json('data.image_url'));
        $this->getJson('/api/programs/'.$program->id)
            ->assertOk()
            ->assertJsonPath('data.image_url', $created->json('data.image_url'));
        $this->patchJson('/api/programs/'.$program->id, [
            'deskripsi' => 'Deskripsi diperbarui tanpa mengganti gambar.',
        ])
            ->assertOk()
            ->assertJsonPath('data.image', $imagePath);

        $updated = $this->post('/api/programs/'.$program->id, [
            '_method' => 'PUT',
            'nama' => 'Program dengan Gambar',
            'deskripsi' => 'Deskripsi program.',
            'image' => UploadedFile::fake()->create('program-baru.png', 10),
        ], ['Accept' => 'application/json'])
            ->assertOk();

        $newImagePath = $updated->json('data.image');
        $this->assertNotSame($imagePath, $newImagePath);
        Storage::disk('public')->assertMissing($imagePath);
        Storage::disk('public')->assertExists($newImagePath);

        $this->deleteJson('/api/programs/'.$program->id)
            ->assertOk();
        Storage::disk('public')->assertMissing($newImagePath);
    }

    public function test_program_image_validation_rejects_non_images_and_files_over_two_megabytes(): void
    {
        Storage::fake('public');
        $this->withToken($this->jwtForUser(User::factory()->create()));

        $this->post('/api/programs', [
            'nama' => 'Program Invalid',
            'deskripsi' => 'Deskripsi program.',
            'image' => UploadedFile::fake()->createWithContent('dokumen.txt', 'bukan gambar'),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);

        $this->post('/api/programs', [
            'nama' => 'Program Terlalu Besar',
            'deskripsi' => 'Deskripsi program.',
            'image' => UploadedFile::fake()->create('besar.jpg', 2049),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);
    }

    public function test_program_page_provides_the_api_crud_client(): void
    {
        $this->get('/programs')
            ->assertOk()
            ->assertSee('id="login-form"', false)
            ->assertSee('id="program-editor"', false)
            ->assertSee('id="program-list"', false)
            ->assertSee("apiRequest('/programs', { method: 'GET' })", false)
            ->assertSee("formData.append('_method', 'PUT')", false)
            ->assertSee("method: 'DELETE'", false);
    }

    public function test_all_program_endpoints_reject_missing_jwt(): void
    {
        $program = Program::create([
            'nama' => 'Program Uji JWT',
            'deskripsi' => 'Digunakan untuk pengujian autentikasi.',
        ]);

        $this->getJson('/api/programs')->assertUnauthorized();
        $this->postJson('/api/programs', [])->assertUnauthorized();
        $this->getJson('/api/programs/'.$program->id)->assertUnauthorized();
        $this->putJson('/api/programs/'.$program->id, [])->assertUnauthorized();
        $this->patchJson('/api/programs/'.$program->id, [])->assertUnauthorized();
        $this->deleteJson('/api/programs/'.$program->id)->assertUnauthorized();
    }

    public function test_all_program_endpoints_reject_invalid_jwt(): void
    {
        $program = Program::create([
            'nama' => 'Program Uji JWT',
            'deskripsi' => 'Digunakan untuk pengujian autentikasi.',
        ]);

        $this->withToken('invalid-token');

        $this->getJson('/api/programs')->assertUnauthorized();
        $this->postJson('/api/programs', [])->assertUnauthorized();
        $this->getJson('/api/programs/'.$program->id)->assertUnauthorized();
        $this->putJson('/api/programs/'.$program->id, [])->assertUnauthorized();
        $this->patchJson('/api/programs/'.$program->id, [])->assertUnauthorized();
        $this->deleteJson('/api/programs/'.$program->id)->assertUnauthorized();
    }

    public function test_expired_jwt_is_rejected(): void
    {
        $user = User::factory()->create();
        $now = time();

        $expiredToken = JWT::encode([
            'iss' => config('app.url'),
            'sub' => $user->id,
            'iat' => $now - 7200,
            'exp' => $now - 3600,
        ], $this->jwtSecret(), 'HS256');

        $this->withToken($expiredToken)
            ->getJson('/api/programs')
            ->assertUnauthorized();
    }

    private function jwtForUser(User $user): string
    {
        $now = time();

        return JWT::encode([
            'iss' => config('app.url'),
            'sub' => $user->id,
            'iat' => $now,
            'exp' => $now + 3600,
        ], $this->jwtSecret(), 'HS256');
    }

    private function jwtSecret(): string
    {
        $secret = env('JWT_SECRET');

        return is_string($secret) && $secret !== '' ? $secret : (string) config('app.key');
    }
}
