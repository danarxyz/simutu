<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Horizon mencocokkan APP_ENV dengan kunci di config('horizon.environments').
 * Kalau tidak ketemu, ProvisioningPlan::deploy() berhenti tanpa menjalankan
 * satu supervisor pun: Horizon hidup, dashboard tampil, tapi tidak ada job yang
 * diproses dan tidak ada error yang muncul. Kegagalan sunyi seperti itu hanya
 * ketahuan setelah notifikasi WhatsApp tidak sampai berjam-jam.
 */
class HorizonEnvironmentTest extends TestCase
{
    /** Environment yang benar-benar dipakai untuk menjalankan aplikasi. */
    private const DEPLOYED_ENVIRONMENTS = ['local', 'staging', 'production'];

    public function test_every_deployed_environment_has_horizon_supervisors(): void
    {
        $configured = array_keys(config('horizon.environments'));

        foreach (self::DEPLOYED_ENVIRONMENTS as $env) {
            $this->assertContains(
                $env,
                $configured,
                "config/horizon.php tidak punya kunci '{$env}'. Dengan APP_ENV={$env}, ".
                'Horizon tidak akan menjalankan supervisor apa pun dan antrean berhenti diam-diam.'
            );
        }
    }

    public function test_every_queue_lane_is_covered_in_each_environment(): void
    {
        // Setiap antrean yang dipakai job harus punya supervisor, kalau tidak
        // job-nya menumpuk tanpa pernah diambil.
        $lanes = ['default', 'exports', 'scheduled', 'wa'];

        foreach (self::DEPLOYED_ENVIRONMENTS as $env) {
            $covered = collect(config("horizon.environments.{$env}", []))
                ->keys()
                ->flatMap(fn (string $supervisor) => (array) config("horizon.defaults.{$supervisor}.queue", []))
                ->all();

            foreach ($lanes as $lane) {
                $this->assertContains(
                    $lane,
                    $covered,
                    "Antrean '{$lane}' tidak ditangani supervisor mana pun di environment '{$env}'."
                );
            }
        }
    }
}
