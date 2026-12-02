<?php

namespace App\Http\Controllers;

use App\Services\CatalogAuditExcelService;
use App\Services\InitialInventoryImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryImportController extends Controller
{
    public function __construct(
        private readonly InitialInventoryImportService $importer
    ) {
    }

    /**
     * Analiza el Excel General (02 EXCEL GENERAL) con sus 5 pestañas y colores de estado.
     */
    public function preview(Request $request): JsonResponse
    {
        $request->validate([
            'excel_file' => ['required', 'file', 'mimes:xlsx,xls,csv,bin', 'max:51200'],
        ], [
            'excel_file.required' => 'Debe seleccionar el archivo Excel General (.xlsx).',
            'excel_file.mimes' => 'El archivo debe ser de formato .xlsx o .xls.',
            'excel_file.max' => 'El archivo no puede exceder los 50MB.',
        ]);

        $file = $request->file('excel_file');
        $result = $this->importer->extractPreview(
            $file->getRealPath(),
            $file->getClientOriginalName()
        );

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    /**
     * Ejecuta la carga masiva del inventario inicial confirmado en la mesa de Staging.
     */
    public function commit(Request $request): JsonResponse
    {
        $data = $request->validate([
            'staging_token' => ['required', 'uuid'],
            'generate_internal_serials' => ['sometimes', 'boolean'],
            'sync_variant_prices' => ['sometimes', 'boolean'],
            'branch_overrides' => ['sometimes', 'nullable', 'array'],
            'branch_overrides.*' => ['nullable', 'integer', 'exists:branches,id'],
            'variant_overrides' => ['sometimes', 'nullable', 'array'],
            'variant_overrides.*.cpu' => ['sometimes', 'nullable', 'string', 'max:120'],
            'variant_overrides.*.ram_gb' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:512'],
            'variant_overrides.*.storage_capacity' => ['sometimes', 'nullable', 'string', 'max:30'],
            'variant_overrides.*.storage_type' => ['sometimes', 'nullable', 'string', 'max:40'],
            'variant_overrides.*.gpu' => ['sometimes', 'nullable', 'string', 'max:120'],
            'groups' => ['required', 'array', 'min:1'],
            'groups.*.group_key' => ['required', 'string', 'max:255'],
            'groups.*.action' => ['required', 'string', 'in:IMPORT,SKIP'],
            'groups.*.product_id' => ['required_if:groups.*.action,IMPORT', 'nullable', 'integer', 'exists:products,id'],
        ]);

        $result = $this->importer->commitImport($data, auth()->id());

        return response()->json([
            'success' => true,
            'message' => "Inventario inicial cargado: {$result['created_units']} equipos registrados ({$result['created_variants']} variantes, {$result['updated_prices']} precios).",
            'data' => $result,
        ], 201);
    }

    /**
     * Audita el Excel General sin escribir en BD y descarga un Excel con 3 pestañas:
     * AUDITORIA_FILAS, AUDITORIA_VARIANTES y plantilla limpia (I.G.) con PRODUCT_ID.
     */
    public function exportAudit(Request $request, CatalogAuditExcelService $auditService): StreamedResponse
    {
        $request->validate([
            'excel_file' => ['required', 'file', 'mimes:xlsx,xls,csv,bin', 'max:51200'],
        ], [
            'excel_file.required' => 'Debe seleccionar el archivo Excel General (.xlsx).',
            'excel_file.mimes' => 'El archivo debe ser de formato .xlsx o .xls.',
            'excel_file.max' => 'El archivo no puede exceder los 50MB.',
        ]);

        $file = $request->file('excel_file');
        $spreadsheet = $auditService->generateInitialStockAuditSpreadsheet(
            $file->getRealPath(),
            $file->getClientOriginalName()
        );
        $fileName = 'auditoria_stock_inicial_'.now()->format('Y-m-d').'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
