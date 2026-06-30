<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        Role::where('name', 'unit_manager')->update(['name' => 'penanggungjawab_unit']);
        Role::where('name', 'unit_operator')->update(['name' => 'pengisi_data_unit']);
    }

    public function down(): void
    {
        Role::where('name', 'penanggungjawab_unit')->update(['name' => 'unit_manager']);
        Role::where('name', 'pengisi_data_unit')->update(['name' => 'unit_operator']);
    }
};
