<?php

namespace Tests\Feature;

use App\Http\Controllers\OsdsResourceController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OsdsResourcesTest extends TestCase
{
    use RefreshDatabase;

    public function test_organization_account_sees_the_combined_plan_and_other_resource_pages(): void
    {
        $osds = User::factory()->create([
            'role' => 'osds',
            'is_superadmin' => false,
        ]);

        $resources = [
            'osds.resources.qbedp-aligned-dedp' => 'QBEDP-Aligned DEDP 2026–2035',
            'osds.resources.pmis-wfp-osds' => 'PMIS/WFP OSDS',
            'osds.resources.rmea-quarterly-reporting-template' => 'RMEA Quarterly Reporting Template',
        ];

        $sidebar = Livewire::actingAs($osds)->test('sidebar');
        $items = $sidebar->instance()->items();

        foreach ($resources as $route => $label) {
            $sidebar->assertSee($label);
            $this->assertContains($route, array_column($items, 'route'));

            $response = $this->actingAs($osds)->get(route($route));
            $response->assertOk()->assertSee($label);

            if ($route === 'osds.resources.pmis-wfp-osds') {
                $response->assertSee('Fill Up Form')
                    ->assertSee('Download blank template')
                    ->assertSee('Upload and import');
            } elseif ($route === 'osds.resources.qbedp-aligned-dedp') {
                $response->assertSee('QBEDP and DEDP are presented together')
                    ->assertSee('View available documents')
                    ->assertSee('QBEDP-Aligned-DEDP-2026-2035')
                    ->assertSee('Preview')
                    ->assertSee('Live preview of QBEDP-Aligned DEDP 2026–2035 PDF')
                    ->assertDontSee('This is a placeholder page.');
            } elseif ($route === 'osds.resources.rmea-quarterly-reporting-template') {
                $response->assertSee('Report details')
                    ->assertSee('Download blank template')
                    ->assertSee('Upload and import')
                    ->assertDontSee('This is a placeholder page.');
            } else {
                $response->assertSee('This is a placeholder page.');
            }
        }

        $this->assertSame(
            array_values($resources),
            array_column(array_filter($items, fn (array $item): bool => $item['section'] === 'Resources'), 'label'),
        );

        $this->assertNotContains('DEDP (Abridged Version)', array_column($items, 'label'));
        $this->actingAs($osds)
            ->get(route('osds.resources.dedp-abridged'))
            ->assertOk()
            ->assertSee('View available documents');
    }

    public function test_cid_sgod_and_osds_accounts_can_preview_the_combined_plan_pdf(): void
    {
        foreach (['cid', 'sgod', 'osds'] as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'is_superadmin' => false,
            ]);

            $sidebar = Livewire::actingAs($user)->test('sidebar');

            $sidebar->assertSee('QBEDP-Aligned DEDP 2026–2035')
                ->assertSee('PMIS/WFP OSDS')
                ->assertSee('RMEA Quarterly Reporting Template');
            $sidebar->assertDontSee('DEDP (Abridged Version)');

            foreach (OsdsResourceController::sidebarResources() as $resource) {
                $this->actingAs($user)
                    ->withSession([
                        'auth_password_fingerprint' => hash('sha256', $user->getAuthPassword()),
                    ])
                    ->get(route($resource['route']))
                    ->assertOk()
                    ->assertSee($resource['title']);
            }

            $this->actingAs($user)
                ->get(route('osds.resources.qbedp-aligned-dedp.preview'))
                ->assertOk()
                ->assertHeader('Content-Type', 'application/pdf')
                ->assertHeader('Content-Disposition', 'inline; filename=QBEDP-Aligned-DEDP-2026-2035.pdf');
        }
    }

    public function test_multi_role_cid_or_sgod_account_sees_resources(): void
    {
        foreach (['cid', 'sgod'] as $role) {
            $user = User::factory()->create([
                'role' => 'viewer',
                'is_superadmin' => false,
            ]);
            $user->syncRoles(['viewer', $role]);

            Livewire::actingAs($user)
                ->test('sidebar')
                ->assertSee('QBEDP-Aligned DEDP 2026–2035')
                ->assertDontSee('DEDP (Abridged Version)')
                ->assertSee('PMIS/WFP OSDS')
                ->assertSee('RMEA Quarterly Reporting Template');
        }
    }

    public function test_accounts_without_resource_roles_cannot_open_resource_pages(): void
    {
        $viewer = User::factory()->create([
            'role' => 'viewer',
            'is_superadmin' => false,
        ]);

        $this->actingAs($viewer)
            ->get(route('osds.resources.dedp-abridged'))
            ->assertNotFound();

        $this->actingAs($viewer)
            ->get(route('osds.resources.qbedp-aligned-dedp.preview'))
            ->assertNotFound();

        Livewire::actingAs($viewer)
            ->test('sidebar')
            ->assertDontSee('DEDP (Abridged Version)')
            ->assertDontSee('QBEDP-Aligned DEDP 2026–2035')
            ->assertDontSee('PMIS/WFP OSDS')
            ->assertDontSee('RMEA Quarterly Reporting Template');
    }
}
