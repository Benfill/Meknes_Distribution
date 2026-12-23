<?php

namespace Tests\Feature;

use App\Models\ClientFile;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    private static array $keys = [];

    private User $admin;
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useTemporaryPassportKeys();
        Storage::fake('public');
        Storage::fake(ClientFile::DISK);
        $this->seed(PermissionsSeeder::class);
        $this->admin = $this->user('admin');
        $this->staff = $this->user('sub-admin');
    }

    public static function protectedRoutes(): array
    {
        return array_map(fn ($route) => explode(' ', $route), [
            'GET users', 'POST users', 'PUT users/1', 'DELETE users/1', 'PUT users/softDelete/1',
            'POST users/assignRole', 'POST users/picture', 'GET clients', 'GET clients/1', 'POST clients',
            'PUT clients/1', 'DELETE clients/1', 'GET clientFiles', 'POST clientFiles', 'PUT clientFiles/1',
            'DELETE clientFiles/1', 'GET clientFiles/download/1', 'GET clientFiles/download/files',
            'GET clientFiles/download/file/1/1', 'POST clientFiles/upload', 'POST clientFiles/file/rename',
            'DELETE clientFiles/file/delete', 'GET suppliers', 'POST suppliers', 'GET products', 'POST products',
            'GET categories', 'GET subCategories', 'GET stats', 'GET stats/search/1', 'GET stats/communes',
            'GET mails', 'POST mails', 'GET archives', 'POST archives',
        ]);
    }

    #[DataProvider('protectedRoutes')]
    public function test_visitors_are_rejected(string $method, string $path): void
    {
        $this->json($method, "/api/$path")->assertUnauthorized();
    }

    #[DataProvider('protectedRoutes')]
    public function test_users_without_a_role_are_rejected(string $method, string $path): void
    {
        $user = User::factory()->create();
        Passport::actingAs($user, [], 'api');
        $body = $path === 'users/1' || $path === 'users/picture'
            ? ['user_id' => $this->staff->id, 'picture' => UploadedFile::fake()->image('a.png')]
            : [];

        $this->json($method, "/api/$path", $body)->assertForbidden();
    }

    #[DataProvider('adminRoutes')]
    public function test_staff_cannot_manage_users_or_see_statistics(string $method, string $path): void
    {
        Passport::actingAs($this->staff, [], 'api');

        $this->json($method, '/api/' . str_replace('{id}', $this->admin->id, $path), [
            'name' => 'x', 'email' => 'x@example.com', 'password' => 'long-enough', 'user_id' => $this->staff->id,
            'role_id' => $this->role('admin'),
        ])->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $this->admin->id, 'is_deleted' => 'no', 'email' => $this->admin->email]);
        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
        $this->assertFalse($this->staff->fresh()->hasRole('admin'));
    }

    public static function adminRoutes(): array
    {
        return array_map(fn ($route) => explode(' ', $route), [
            'GET users', 'POST users', 'PUT users/{id}', 'DELETE users/{id}', 'PUT users/softDelete/{id}',
            'POST users/assignRole', 'GET stats', 'GET stats/search/1', 'GET stats/groups',
        ]);
    }

    public function test_staff_can_do_daily_work(): void
    {
        Passport::actingAs($this->staff, [], 'api');

        foreach (['clients', 'clientFiles', 'products', 'suppliers', 'categories', 'subCategories', 'mails',
            'archives', 'stats/communes', 'stats/trending'] as $path) {
            $this->getJson("/api/$path")->assertOk();
        }
    }

    public function test_staff_can_edit_their_profile_but_not_their_role(): void
    {
        Passport::actingAs($this->staff, [], 'api');
        $url = "/api/users/{$this->staff->id}";
        $profile = ['name' => 'New name', 'email' => $this->staff->email];

        $this->putJson($url, $profile + ['role_id' => $this->role('admin')])->assertForbidden();
        $this->assertSame(['sub-admin'], $this->staff->fresh()->getRoleNames()->all());

        $this->putJson($url, $profile + ['role_id' => $this->role('sub-admin')])->assertOk();
        $this->assertSame('New name', $this->staff->fresh()->name);
    }

    public function test_staff_cannot_change_another_users_picture(): void
    {
        Passport::actingAs($this->staff, [], 'api');
        $picture = fn () => UploadedFile::fake()->image('me.png');

        $this->post('/api/users/picture', ['user_id' => $this->admin->id, 'picture' => $picture()])->assertForbidden();
        $this->post('/api/users/picture', ['user_id' => $this->staff->id, 'picture' => $picture()])->assertOk();
        $this->assertSame('public', $this->staff->fresh()->getFirstMedia('user_picture')->disk);
    }

    public function test_admin_manages_users(): void
    {
        Passport::actingAs($this->admin, [], 'api');

        $id = $this->postJson('/api/users', [
            'name' => 'Sara', 'email' => 'sara@example.com', 'password' => 'long-enough',
        ])->assertOk()->json('data.user.id');
        $this->postJson('/api/users/assignRole', ['user_id' => $id, 'role_id' => $this->role('admin')])->assertOk();
        $this->assertTrue(User::find($id)->hasRole('admin'));
        $this->putJson("/api/users/$id", [
            'name' => 'Sara', 'email' => 'sara@example.com', 'role_id' => $this->role('sub-admin'),
        ])->assertOk();
        $this->assertSame(['sub-admin'], User::find($id)->getRoleNames()->all());
        $this->putJson("/api/users/softDelete/$id")->assertOk();
        $this->deleteJson("/api/users/$id")->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $id]);

        $this->putJson("/api/users/softDelete/{$this->admin->id}")->assertUnprocessable();
        $this->deleteJson("/api/users/{$this->admin->id}")->assertUnprocessable();
    }

    public function test_archive_only_restores_known_categories(): void
    {
        $supplier = $this->supplier(['is_deleted' => 'yes']);
        $archivedUser = $this->user('sub-admin', ['is_deleted' => 'yes']);
        Passport::actingAs($this->staff, [], 'api');

        foreach (['roles', 'oauth_clients', "suppliers SET name = 'x' --", 'suppliers,id'] as $category) {
            $this->postJson('/api/archives', ['id' => $supplier->id, 'category' => $category])->assertUnprocessable();
        }
        $this->assertSame('yes', $supplier->fresh()->is_deleted);

        $this->postJson('/api/archives', ['id' => $archivedUser->id, 'category' => 'users'])->assertForbidden();
        $this->getJson('/api/archives')->assertOk()->assertJsonCount(0, 'users')->assertJsonCount(1, 'suppliers');

        $this->postJson('/api/archives', ['id' => $supplier->id, 'category' => 'suppliers'])->assertOk();
        $this->assertSame('no', $supplier->fresh()->is_deleted);

        Passport::actingAs($this->admin, [], 'api');
        $this->postJson('/api/archives', ['id' => $archivedUser->id, 'category' => 'users'])->assertOk();
        $this->assertSame('no', $archivedUser->fresh()->is_deleted);
    }

    public function test_documents_are_stored_privately_and_need_a_login(): void
    {
        $file = $this->clientFile();
        Passport::actingAs($this->staff, [], 'api');
        $this->post('/api/clientFiles/upload', [
            'client_file_id' => $file->id,
            'uploadFiles' => [UploadedFile::fake()->create('contract.pdf', 10, 'application/pdf')],
        ])->assertOk();

        $media = $file->getMedia('client_files')->first();
        $this->assertSame(ClientFile::DISK, $media->disk);
        Storage::disk(ClientFile::DISK)->assertExists("$media->id/contract.pdf");
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertStringNotContainsString(storage_path('app/public'), config('filesystems.disks.documents.root'));

        $this->get("/api/clientFiles/download/file/$file->id/$media->id")->assertOk()->assertDownload('contract.pdf');
        $this->get("/api/clientFiles/download/$file->id")->assertOk();
    }

    public function test_uploads_accept_documents_only(): void
    {
        $file = $this->clientFile();
        Passport::actingAs($this->staff, [], 'api');

        $this->postJson('/api/clientFiles/upload', [
            'client_file_id' => $file->id,
            'uploadFiles' => [UploadedFile::fake()->createWithContent('page.html', '<script>alert(1)</script>')],
        ])->assertUnprocessable();
        $this->putJson("/api/clientFiles/$file->id", [
            'file_name' => 'test', 'commune_id' => $file->commune_id, 'exploitation_surface' => 1,
            'files' => [UploadedFile::fake()->createWithContent('page.html', '<script>alert(1)</script>')],
        ])->assertUnprocessable();
        $this->assertCount(0, $file->fresh()->getMedia('*'));
    }

    public function test_rename_keeps_the_extension_and_the_folder(): void
    {
        $file = $this->clientFile();
        $media = $file->addMediaFromString('%PDF')->usingFileName('a.pdf')->toMediaCollection('infos', ClientFile::DISK);
        Passport::actingAs($this->staff, [], 'api');

        foreach (['../other/file.pdf', '/etc/passwd', '.htaccess', 'a\\b'] as $name) {
            $this->postJson('/api/clientFiles/file/rename', ['file_id' => $media->id, 'newName' => $name])
                ->assertUnprocessable();
        }
        $this->postJson('/api/clientFiles/file/rename', ['file_id' => $media->id, 'newName' => 'shell.php'])->assertOk();
        $this->assertSame('shell.php.pdf', $media->fresh()->file_name);
        $this->postJson('/api/clientFiles/file/rename', ['file_id' => $media->id, 'newName' => 'Été 2024.pdf'])->assertOk();
        $this->assertSame('Été 2024.pdf', $media->fresh()->file_name);
    }

    public function test_document_routes_do_not_reach_other_media(): void
    {
        $picture = $this->admin->addMediaFromString('x')->usingFileName('me.png')
            ->toMediaCollection('user_picture', 'public');
        Passport::actingAs($this->staff, [], 'api');

        $this->deleteJson('/api/clientFiles/file/delete', ['file_id' => $picture->id])->assertNotFound();
        $this->postJson('/api/clientFiles/file/rename', ['file_id' => $picture->id, 'newName' => 'x'])->assertNotFound();
        $this->assertNotNull($picture->fresh());
    }

    public function test_existing_documents_can_be_moved_to_the_private_disk(): void
    {
        $file = $this->clientFile();
        $document = $file->addMediaFromString('content')->usingFileName('old.pdf')->toMediaCollection('infos', 'public');
        $picture = $this->admin->addMediaFromString('x')->usingFileName('me.png')
            ->toMediaCollection('user_picture', 'public');

        $this->artisan('documents:make-private')->assertSuccessful();

        $this->assertSame(ClientFile::DISK, $document->fresh()->disk);
        $this->assertSame('content', Storage::disk(ClientFile::DISK)->get("$document->id/old.pdf"));
        Storage::disk('public')->assertMissing("$document->id/old.pdf");
        $this->assertSame('public', $picture->fresh()->disk);
        Storage::disk('public')->assertExists("$picture->id/me.png");
    }

    public function test_login_and_archived_accounts(): void
    {
        app(ClientRepository::class)->createPersonalAccessClient(null, 'Test', 'http://localhost');
        $user = $this->user('sub-admin', ['password' => Hash::make('correct-password')]);

        $wrong = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'wrong-password']);
        $unknown = $this->postJson('/api/login', ['email' => 'nobody@example.com', 'password' => 'wrong-password']);
        $wrong->assertUnauthorized();
        $unknown->assertUnauthorized();
        $this->assertSame($wrong->json(), $unknown->json());

        $login = ['email' => $user->email, 'password' => 'correct-password'];
        $token = $this->postJson('/api/login', $login)->assertOk()->json('data.token');
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/clients')->assertOk();

        $user->update(['is_deleted' => 'yes']);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/clients')->assertForbidden();
        $this->postJson('/api/login', $login)->assertUnauthorized();
    }

    private function user(string $role, array $attributes = []): User
    {
        return User::factory()->create($attributes)->assignRole($role);
    }

    private function role(string $name): int
    {
        return Role::findByName($name, 'api')->id;
    }

    private function supplier(array $attributes = []): Supplier
    {
        return Supplier::create($attributes + [
            'name' => 'Supplier', 'remise_f_composition' => '1', 'remise_f' => 1, 'date_debut' => now(),
            'date_fin' => now(),
        ]);
    }

    private function clientFile(): ClientFile
    {
        $region = DB::table('regions')->insertGetId(['name' => 'Region']);
        $province = DB::table('provinces')->insertGetId(['name' => 'Province', 'region_id' => $region]);
        $cercle = DB::table('cercles')->insertGetId(['name' => 'Cercle', 'province_id' => $province]);
        $caidat = DB::table('caidats')->insertGetId(['name' => 'Caidat', 'cercle_id' => $cercle]);
        $commune = DB::table('communes')->insertGetId(['name' => 'Commune', 'caidat_id' => $caidat]);

        return ClientFile::create([
            'file_name' => 'test', 'commune_id' => $commune, 'exploitation_surface' => 1, 'full_address' => 'Address',
        ]);
    }

    private function useTemporaryPassportKeys(): void
    {
        if (!self::$keys) {
            $key = openssl_pkey_new(['private_key_bits' => 2048]);
            openssl_pkey_export($key, $private);
            self::$keys = ['private' => $private, 'public' => openssl_pkey_get_details($key)['key']];
        }

        config(['passport.private_key' => self::$keys['private'], 'passport.public_key' => self::$keys['public']]);
    }
}
