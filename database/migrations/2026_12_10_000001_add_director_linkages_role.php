<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        Role::findOrCreate('director-linkages', 'web');
    }

    public function down(): void
    {
        Role::query()
            ->where('name', 'director-linkages')
            ->where('guard_name', 'web')
            ->delete();
    }
};
