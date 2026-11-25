<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Tabla de Lotes / Recepción de Mercadería (Alison / Importación)
        Schema::create('inventory_batches', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique(); // Ej: LOT-2026-001
            $table->string('supplier', 150)->nullable(); // Ej: Alison Import / Miami
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete(); // Almacén recepción física
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->unsignedInteger('expected_quantity')->default(0);
            $table->unsignedInteger('received_quantity')->default(0);
            $table->decimal('total_cost', 12, 2)->nullable();
            $table->enum('status', ['BORRADOR', 'RECIBIDO', 'EN_TESTEO', 'FINALIZADO'])->default('RECIBIDO');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // 2. Asociar lote a la unidad serializada
        Schema::table('inventory_units', function (Blueprint $table) {
            $table->foreignId('batch_id')->nullable()->after('branch_id')->constrained('inventory_batches')->nullOnDelete();
        });

        // 3. Ajustar condition_grade para permitir 'C+' en PostgreSQL de forma limpia
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE inventory_units DROP CONSTRAINT IF EXISTS inventory_units_condition_grade_check;");
            DB::statement("ALTER TABLE inventory_units ALTER COLUMN condition_grade TYPE VARCHAR(10);");
            DB::statement("ALTER TABLE inventory_units ADD CONSTRAINT inventory_units_condition_grade_check CHECK (condition_grade IN ('A', 'B', 'C+', 'C', 'D'));");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inventory_units', function (Blueprint $table) {
            $table->dropConstrainedForeignId('batch_id');
        });

        Schema::dropIfExists('inventory_batches');
    }
};
