<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Filament\Pages\ManageContract;
use App\Filament\Pages\ManageBusinessProfile;
use App\Models\Setting;
use App\Models\User;
use App\Support\ContractTemplate;
use App\Support\BusinessProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class BusinessProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_manager_saves_the_business_identity_with_its_logo(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(ManageBusinessProfile::class)
            ->fillForm([
                'business_name' => 'Atlas Location',
                'business_legal_name' => 'STE Atlas Location',
                'business_city' => 'Tunis',
                'business_logo' => UploadedFile::fake()->image('logo.png', 200, 200),
                'site_show_prices' => false,
                'site_services' => [['title' => 'Wi-Fi', 'description' => 'Fibre dans tous les logements']],
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Identité enregistrée.');

        $this->assertSame('Atlas Location', Setting::valueOf('business_name'));
        $this->assertSame('STE Atlas Location', BusinessProfile::legalName());
        $this->assertSame('0', Setting::valueOf('site_show_prices'));
        $this->assertSame([['title' => 'Wi-Fi', 'description' => 'Fibre dans tous les logements']], BusinessProfile::services());

        $logo = BusinessProfile::value('business_logo');
        $this->assertStringStartsWith('site/', $logo);
        Storage::disk('public')->assertExists($logo);
        $this->get(BusinessProfile::logoUrl())->assertOk();
    }

    public function test_a_replaced_logo_is_deleted_from_the_disk(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('site/old.png', 'old');
        Setting::put('business_logo', 'site/old.png');
        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(ManageBusinessProfile::class)
            ->fillForm(['business_logo' => [UploadedFile::fake()->image('new.png')]])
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
                'contract_title' => 'Contrat de bail',
                'contract_title_ar' => 'عقد تسويغ',
                'contract_articles' => [[
                    'title' => 'Objet',
                    'title_ar' => 'الموضوع',
                    'applies_to' => 'real_estate',
                    'body' => 'Le bailleur loue le bien {bien.reference}.',
                    'body_ar' => 'يكري المكري {bien.reference}.',
                ]],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Contrat de bail', ContractTemplate::value('contract_title'));
        $this->assertSame('عقد تسويغ', ContractTemplate::value('contract_title_ar'));
        $this->assertSame([[
            'title' => 'Objet',
            'title_ar' => 'الموضوع',
            'applies_to' => 'real_estate',
            'body' => 'Le bailleur loue le bien {bien.reference}.',
            'body_ar' => 'يكري المكري {bien.reference}.',
        ]], ContractTemplate::articles());

        Livewire::test(ManageContract::class)->callAction('restoreDefaults');

        $this->assertSame(ContractTemplate::DEFAULT_ARTICLES, ContractTemplate::articles());
    }

    public function test_only_the_manager_configures_the_business_and_the_contract(): void
    {
        $this->actingAs(User::factory()->role(Role::Reception)->create());

        $this->get(ManageBusinessProfile::getUrl())->assertForbidden();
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
