<?php

namespace App\Services;

use App\Models\InventoryUnit;
use App\Models\StockMovement;
use App\Models\UnitGradeHistory;
use Illuminate\Database\Eloquent\Model;

class StockMovementService
{
    /**
     * Registra un movimiento auditado en el historial unificado.
     */
    public function recordMovement(
        InventoryUnit $unit,
        string $movementType,
        string $toStatus,
        ?string $fromStatus = null,
        ?int $fromBranchId = null,
        ?int $toBranchId = null,
        ?int $userId = null,
        ?Model $reference = null,
        ?string $notes = null
    ): StockMovement {
        return StockMovement::create([
            'inventory_unit_id' => $unit->id,
            'movement_type' => $movementType,
            'from_status' => $fromStatus ?? $unit->status,
            'to_status' => $toStatus,
            'from_branch_id' => $fromBranchId ?? $unit->branch_id,
            'to_branch_id' => $toBranchId ?? $unit->branch_id,
            'user_id' => $userId ?? auth()->id(),
            'reference_type' => $reference ? get_class($reference) : null,
            'reference_id' => $reference?->getKey(),
            'notes' => $notes,
        ]);
    }

    /**
     * Registra un cambio o reclasificación de grado estético (CAT).
     */
    public function recordGradeChange(
        InventoryUnit $unit,
        string $newGrade,
        ?string $previousGrade = null,
        ?string $reason = null,
        ?int $userId = null
    ): ?UnitGradeHistory {
        $from = $previousGrade ?? $unit->condition_grade;
        if ($from === $newGrade) {
            return null;
        }

        return UnitGradeHistory::create([
            'inventory_unit_id' => $unit->id,
            'from_grade' => $from,
            'to_grade' => $newGrade,
            'reason' => $reason,
            'user_id' => $userId ?? auth()->id(),
        ]);
    }
}
