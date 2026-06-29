<?php

namespace Tests\Feature\Console\Commands;

use Tests\TestCase;

class DiagnoseWhatsAppTest extends TestCase
{
    public function test_diagnose_command_runs_successfully(): void
    {
        $this->artisan('wa:diagnose')->assertSuccessful();
    }
}
