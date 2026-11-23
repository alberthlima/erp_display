<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'role_id')) {
            return;
        }

        $tableNames = config('permission.table_names');
        $columnNames = config('permission.column_names');
        $rolePivotKey = $columnNames['role_pivot_key'] ?? 'role_id';
        $modelMorphKey = $columnNames['model_morph_key'] ?? 'model_id';

        if (Schema::hasTable($tableNames['model_has_roles'])) {
            DB::table('users')
                ->whereNotNull('role_id')
                ->orderBy('id')
                ->get(['id', 'role_id'])
                ->each(function (object $user) use ($tableNames, $rolePivotKey, $modelMorphKey): void {
                    if (! DB::table($tableNames['roles'])->where('id', $user->role_id)->exists()) {
                        return;
                    }

                    DB::table($tableNames['model_has_roles'])->insertOrIgnore([
                        $rolePivotKey => $user->role_id,
                        'model_type' => User::class,
                        $modelMorphKey => $user->id,
                    ]);
                });
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('role_id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'role_id')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->unsignedBigInteger('role_id')->nullable();
            });
        }

        $tableNames = config('permission.table_names');
        $columnNames = config('permission.column_names');
        $rolePivotKey = $columnNames['role_pivot_key'] ?? 'role_id';
        $modelMorphKey = $columnNames['model_morph_key'] ?? 'model_id';

        if (! Schema::hasTable($tableNames['model_has_roles'])) {
            return;
        }

        DB::table($tableNames['model_has_roles'])
            ->where('model_type', User::class)
            ->orderBy($rolePivotKey)
            ->get([$modelMorphKey, $rolePivotKey])
            ->each(function (object $assignment) use ($rolePivotKey, $modelMorphKey): void {
                DB::table('users')
                    ->where('id', $assignment->{$modelMorphKey})
                    ->whereNull('role_id')
                    ->update(['role_id' => $assignment->{$rolePivotKey}]);
            });
    }
};
