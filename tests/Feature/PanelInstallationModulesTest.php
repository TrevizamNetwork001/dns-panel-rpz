<?php

namespace Tests\Feature;

use App\Models\RecursiveDnsServer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PanelInstallationModulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_release_notes_match_public_version_and_respect_roles(): void
    {
        $version = json_decode(file_get_contents(base_path('composer.json')), true)['version'];
        $this->get('/')->assertOk()->assertSeeText("Ver. $version");
        $this->get(route('novidades.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->cliente()->create())->get(route('novidades.index'))->assertOk()
            ->assertSeeText("Novidades da versão v$version")
            ->assertSeeTextInOrder(["v$version ·", 'Entrega da RPZ.', 'Botnet C2.', 'v1.0.0 · Novembro'])
            ->assertDontSeeText('Os totais diários do Fail2ban');
        $this->actingAs(User::factory()->admin()->create())->get(route('novidades.index'))->assertOk()
            ->assertSeeText("v$version ·")->assertSeeText('Os totais diários do Fail2ban');
    }

    public function test_new_installation_includes_recursive_dns_and_catalog(): void
    {
        $this->assertTrue(Schema::hasColumn('recursive_dns_servers', 'password_hint'));
        $this->assertSame(0, RecursiveDnsServer::count());
        $this->actingAs(User::factory()->admin()->create());
        foreach (['dns-recursivo.index', 'dns-recursivo.create', 'listas.botnet-c2'] as $name) {
            $this->get(route($name))->assertOk();
        }
        $this->get(route('listas.index'))->assertOk()->assertSee('botnet.cl');
    }

    public function test_management_pages_are_restricted_to_admins(): void
    {
        $this->actingAs(User::factory()->cliente()->create());
        foreach (['dns-recursivo.index', 'dns-recursivo.create', 'listas.botnet-c2'] as $name) {
            $this->get(route($name))->assertForbidden();
        }
    }
}
