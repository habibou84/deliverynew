<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsDeliveryWorld;
use Tests\TestCase;

/**
 * Page de téléchargement de l'application Android des livreurs : dépôt par le workflow GitHub (jeton), page,
 * fichier APK, version en ligne pour annoncer la mise à jour.
 */
class CourierAppDownloadTest extends TestCase
{
    use BuildsDeliveryWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['services.app_upload.token' => 'jeton-depot']);
    }

    private function apk(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('app-release.apk', "PK\x03\x04".str_repeat('x', 2048));
    }

    private function upload(array $data, ?string $token = 'jeton-depot')
    {
        return $this->withHeaders(['X-Upload-Token' => (string) $token])->post('/api/public/apps/livreur', $data, ['Accept' => 'application/json']);
    }

    public function test_the_workflow_publishes_a_new_version_and_the_page_offers_it(): void
    {
        $this->get('/app/livreur')->assertOk()->assertSee('bientôt disponible');
        $this->get('/app/livreur.apk')->assertNotFound();

        $this->upload(['file' => $this->apk(), 'version_code' => 1005, 'version_name' => '1.5'])->assertCreated()
            ->assertJsonPath('data.version_code', 1005);

        $this->get('/app/livreur')->assertOk()->assertSee("Télécharger l'application", false)->assertSee('Version 1.5');
        $this->get('/app/livreur.apk')->assertOk()->assertHeader('Content-Type', 'application/vnd.android.package-archive');
        $this->getJson('/api/public/apps/livreur')->assertOk()->assertJsonPath('data.version_name', '1.5')
            ->assertJsonPath('data.download_url', url('/app/livreur.apk'));
    }

    public function test_wrong_token_old_version_or_not_an_apk_are_refused(): void
    {
        $this->upload(['file' => $this->apk(), 'version_code' => 1005, 'version_name' => '1.5'], 'mauvais')->assertForbidden();
        $this->upload(['file' => UploadedFile::fake()->createWithContent('x.apk', 'pas une archive'), 'version_code' => 1005, 'version_name' => '1.5'])->assertUnprocessable();

        $this->upload(['file' => $this->apk(), 'version_code' => 1005, 'version_name' => '1.5'])->assertCreated();
        $this->upload(['file' => $this->apk(), 'version_code' => 1004, 'version_name' => '1.4'])->assertUnprocessable();

        // Sans jeton configuré sur le serveur : aucun dépôt possible
        config(['services.app_upload.token' => null]);
        $this->upload(['file' => $this->apk(), 'version_code' => 1006, 'version_name' => '1.6'], '')->assertForbidden();
    }

    public function test_the_gateway_app_is_published_and_offered_in_the_console_and_the_agency_settings(): void
    {
        $this->buildWorld();
        $root = User::factory()->withRole(Role::SuperAdmin)->create(['company_id' => null]);
        $this->get('/app/passerelle.apk')->assertNotFound();
        Sanctum::actingAs($root);
        $this->getJson('/api/v1/console/wave')->assertOk()->assertJsonPath('data.gateway.app', null);

        // Dépôt par le workflow, avec le même jeton ; l'application des livreurs n'est pas touchée
        $post = fn (array $data, string $token = 'jeton-depot') => $this->withHeaders(['X-Upload-Token' => $token])->post('/api/public/apps/passerelle', $data, ['Accept' => 'application/json']);
        $post(['file' => $this->apk(), 'version_code' => 1012, 'version_name' => '2.12'], 'mauvais')->assertForbidden();
        $post(['file' => $this->apk(), 'version_code' => 1012, 'version_name' => '2.12'])->assertCreated()->assertJsonPath('data.version_name', '2.12');
        $post(['file' => $this->apk(), 'version_code' => 1011, 'version_name' => '2.11'])->assertUnprocessable();
        $this->get('/app/livreur.apk')->assertNotFound();
        $this->get('/app/passerelle.apk')->assertOk()->assertHeader('Content-Type', 'application/vnd.android.package-archive')
            ->assertHeader('Content-Disposition', 'attachment; filename=jibiat-passerelle-2.12.apk');

        // Console et réglages de l'agence : lien de téléchargement et version
        $this->getJson('/api/v1/console/wave')->assertJsonPath('data.gateway.app.version_name', '2.12')
            ->assertJsonPath('data.gateway.app.download_url', url('/app/passerelle.apk'));
        Sanctum::actingAs($this->admin);
        $this->getJson("/api/v1/companies/{$this->company->id}")->assertJsonPath('data.wave_gateway.app.version_name', '2.12');
    }

    public function test_the_courier_app_reads_the_latest_version(): void
    {
        $this->buildWorld();
        $this->upload(['file' => $this->apk(), 'version_code' => 1007, 'version_name' => '1.7'])->assertCreated();

        Sanctum::actingAs($this->courierA->user);
        $this->getJson('/api/v1/courier/app')->assertOk()->assertJsonPath('data.version_code', 1007);
    }
}
