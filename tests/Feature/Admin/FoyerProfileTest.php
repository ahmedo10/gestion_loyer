<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Filament\Pages\ManageContract;
use App\Filament\Pages\ManageFoyerProfile;
use App\Models\Setting;
use App\Models\User;
use App\Support\ContractTemplate;
use App\Support\FoyerProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class FoyerProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_manager_saves_the_foyer_identity_with_its_logo(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(ManageFoyerProfile::class)
            ->fillForm([
                'foyer_name' => 'Atlas Foyer',
                'foyer_legal_name' => 'STE Atlas Foyer',
                'foyer_city' => 'Manouba',
                'foyer_logo' => UploadedFile::fake()->image('logo.png', 200, 200),
                'site_show_prices' => false,
                'site_services' => [['title' => 'Wi-Fi', 'description' => 'Fibre dans tout le foyer']],
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Identité du foyer enregistrée.');

        $this->assertSame('Atlas Foyer', Setting::valueOf('foyer_name'));
        $this->assertSame('STE Atlas Foyer', FoyerProfile::legalName());
        $this->assertSame('0', Setting::valueOf('site_show_prices'));
        $this->assertSame([['title' => 'Wi-Fi', 'description' => 'Fibre dans tout le foyer']], FoyerProfile::services());

        $logo = FoyerProfile::value('foyer_logo');
        $this->assertStringStartsWith('site/', $logo);
        Storage::disk('public')->assertExists($logo);
        $this->get(FoyerProfile::logoUrl())->assertOk();
    }

    public function test_a_replaced_logo_is_deleted_from_the_disk(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('site/old.png', 'old');
        Setting::put('foyer_logo', 'site/old.png');
        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(ManageFoyerProfile::class)
            ->fillForm(['foyer_logo' => [UploadedFile::fake()->image('new.png')]])
            ->call('save')
            ->assertHasNoFormErrors();

        Storage::disk('public')->assertMissing('site/old.png');
    }

    public function test_the_manager_edits_and_restores_the_contract_template(): void
    {
        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(ManageContract::class)
            ->assertSee('{locataire.nom}')
            ->fillForm([
                'contract_title' => 'Contrat d\'hébergement',
                'contract_articles' => [['title' => 'Objet', 'body' => 'Le foyer loue le lit {chambre.lit}.']],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Contrat d\'hébergement', ContractTemplate::value('contract_title'));
        $this->assertSame([['title' => 'Objet', 'body' => 'Le foyer loue le lit {chambre.lit}.']], ContractTemplate::articles());

        Livewire::test(ManageContract::class)->callAction('restoreDefaults');

        $this->assertSame(ContractTemplate::DEFAULT_ARTICLES, ContractTemplate::articles());
    }

    public function test_only_the_manager_configures_the_foyer_and_the_contract(): void
    {
        $this->actingAs(User::factory()->role(Role::Reception)->create());

        $this->get(ManageFoyerProfile::getUrl())->assertForbidden();
        $this->get(ManageContract::getUrl())->assertForbidden();
    }

    public function test_the_media_route_only_serves_the_site_folder(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('site/photo.jpg', 'jpeg');
        Storage::disk('public')->put('expenses/secret.pdf', 'pdf');

        $this->get('/media/site/photo.jpg')->assertOk();
        $this->get('/media/expenses/secret.pdf')->assertNotFound();
        $this->get('/media/site/../expenses/secret.pdf')->assertNotFound();
    }
}
