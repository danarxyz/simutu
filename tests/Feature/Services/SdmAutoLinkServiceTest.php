<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\User;
use App\Services\SdmAutoLinkService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SdmAutoLinkServiceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        config([
            'services.sdm.url' => 'http://sdm.test',
            'services.sdm.public_url' => 'http://sdm.public.test',
            'services.sdm.client_key' => 'test-key',
            'services.sdm.client_name' => 'simutu',
        ]);
    }

    public function test_apply_links_the_user_whose_nip_matches_exactly_one_sdm_employee(): void
    {
        $user = User::factory()->create(['nip' => '30001111', 'sdm_user_id' => null, 'auth_provider' => 'local']);

        $this->fakeSearch([$this->employee(901, '30001111', 'Pegawai Satu')]);

        $result = app(SdmAutoLinkService::class)->apply();

        $this->assertSame(['matched' => 1, 'ambiguous' => 0, 'taken' => 0, 'not_found' => 0], $result);

        $user->refresh();
        $this->assertSame(901, (int) $user->sdm_user_id);
        $this->assertSame('sdm', $user->auth_provider);
    }

    public function test_preview_reports_the_match_without_saving_anything(): void
    {
        $user = User::factory()->create(['nip' => '30002222', 'sdm_user_id' => null]);

        $this->fakeSearch([$this->employee(902, '30002222', 'Pegawai Dua')]);

        $preview = app(SdmAutoLinkService::class)->preview();

        $this->assertTrue($preview['enabled']);
        $this->assertCount(1, $preview['matched']);
        $this->assertSame('30002222', $preview['matched'][0]['nip']);

        $user->refresh();
        $this->assertNull($user->sdm_user_id);
    }

    public function test_two_sdm_employees_sharing_a_nip_are_left_for_manual_linking(): void
    {
        $user = User::factory()->create(['nip' => '30003333', 'sdm_user_id' => null]);

        $this->fakeSearch([
            $this->employee(903, '30003333', 'Kembar Satu'),
            $this->employee(904, '30003333', 'Kembar Dua'),
        ]);

        $result = app(SdmAutoLinkService::class)->apply();

        $this->assertSame(0, $result['matched']);
        $this->assertSame(1, $result['ambiguous']);

        $user->refresh();
        $this->assertNull($user->sdm_user_id);
    }

    public function test_sdm_employee_already_linked_to_another_account_is_not_stolen(): void
    {
        User::factory()->create(['nip' => '30004444', 'sdm_user_id' => 905, 'auth_provider' => 'sdm']);
        $candidate = User::factory()->create(['nip' => '30005555', 'sdm_user_id' => null]);

        // Pencarian NIP kandidat salah mengembalikan pegawai #905 (data uji,
        // bukan perilaku SDM sungguhan) justru untuk membuktikan unique
        // sdm_user_id tidak pernah ditabrak oleh aksi ini.
        $this->fakeSearch([$this->employee(905, '30005555', 'Sudah Tertaut')]);

        $result = app(SdmAutoLinkService::class)->apply();

        $this->assertSame(0, $result['matched']);
        $this->assertSame(1, $result['taken']);

        $candidate->refresh();
        $this->assertNull($candidate->sdm_user_id);
    }

    public function test_user_without_a_matching_sdm_employee_is_reported_as_not_found(): void
    {
        $user = User::factory()->create(['nip' => '30006666', 'sdm_user_id' => null]);

        $this->fakeSearch([]);

        $result = app(SdmAutoLinkService::class)->apply();

        $this->assertSame(0, $result['matched']);
        $this->assertSame(1, $result['not_found']);

        $user->refresh();
        $this->assertNull($user->sdm_user_id);
    }

    public function test_disabled_when_sso_is_not_configured(): void
    {
        config(['services.sdm.client_key' => '']);

        User::factory()->create(['nip' => '30007777', 'sdm_user_id' => null]);

        Http::fake();

        $preview = app(SdmAutoLinkService::class)->preview();

        $this->assertFalse($preview['enabled']);
        $this->assertSame([], $preview['matched']);

        Http::assertNothingSent();
    }

    /** @param  list<array<string, mixed>>  $employees */
    private function fakeSearch(array $employees): void
    {
        Http::fake(function ($request) use ($employees) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $term = (string) ($query['q'] ?? '');

            $matches = array_values(array_filter(
                $employees,
                fn (array $employee): bool => $term !== '' && str_contains((string) $employee['nip'], $term),
            ));

            return Http::response(['data' => $matches]);
        });
    }

    /** @return array<string, mixed> */
    private function employee(int $id, string $nip, string $name): array
    {
        return [
            'id' => $id,
            'nip' => $nip,
            'username' => 'pegawai'.$id,
            'name' => $name,
            'email' => 'pegawai'.$id.'@example.com',
            'phone' => '08123456789',
            'is_active' => true,
            'unit' => ['id' => 'uuid-igd', 'name' => 'IGD', 'slug' => 'igd'],
        ];
    }
}
