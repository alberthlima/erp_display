<?php

namespace App\Http\Controllers;

use App\Services\CatalogAuditExcelService;
use App\Services\ExcelCatalogExtractorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductImportController extends Controller
{
    public function __construct(
        protected ExcelCatalogExtractorService $extractorService
    ) {}

    /**
     * Sube un archivo Excel (.xlsx / .xls / .csv) y genera la previsualización agrupada (Staging).
     */
    public function preview(Request $request): JsonResponse
    {
        $request->validate([
            'excel_file' => ['required', 'file', 'mimes:xlsx,xls,csv,bin', 'max:51200'], // hasta 50MB
        ], [
            'excel_file.required' => 'Debe seleccionar un archivo Excel para importar.',
            'excel_file.mimes' => 'El archivo debe ser de formato .xlsx o .xls.',
            'excel_file.max' => 'El archivo no puede exceder los 50MB.',
        ]);

        try {
            $file = $request->file('excel_file');
            $realPath = $file->getRealPath();

            $result = $this->extractorService->extractPreview($realPath);

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            Log::error('Error extrayendo catálogo desde Excel:', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Ocurrió un error al procesar el archivo Excel: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Guarda e inserta las Fichas Técnicas aprobadas en el Catálogo Master.
     */
    public function commit(Request $request): JsonResponse
    {
        $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.canonical_model' => ['required_if:items.*.action,CREATE', 'nullable', 'string', 'max:180'],
            'items.*.brand_id' => ['required_if:items.*.action,CREATE', 'nullable', 'integer', 'exists:brands,id'],
            'items.*.category_id' => ['required_if:items.*.action,CREATE', 'nullable', 'integer', 'exists:categories,id'],
            'items.*.action' => ['required', 'string', 'in:CREATE,IGNORE'],
            'items.*.commercial_tier' => ['nullable', 'string', 'max:80'],
            'items.*.common_processors' => ['nullable', 'array'],
        ]);

        try {
            $items = $request->input('items', []);
            $result = $this->extractorService->commitImport($items);

            return response()->json([
                'success' => true,
                'message' => "Se crearon exitosamente {$result['created_count']} Fichas Técnicas maestras.",
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            Log::error('Error confirmando importación de catálogo:', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al guardar las fichas técnicas: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Descarga el Excel de auditoría de Fichas Técnicas actuales con filas resaltadas y observaciones.
     */
    public function exportAudit(CatalogAuditExcelService $auditService): StreamedResponse
    {
        $spreadsheet = $auditService->generateProductsAuditSpreadsheet();
        $fileName = 'auditoria_fichas_tecnicas_' . now()->format('Y-m-d') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Recibe el Excel General y devuelve ese MISMO Excel con todas sus hojas intactas
     * (preservando los colores de DETALLES) + filas observadas resaltadas para verficacion.
     */
    public function exportObservedExcel(Request $request, CatalogAuditExcelService $auditService): StreamedResponse
    {
        $request->validate([
            'excel_file' => ['required', 'file', 'mimes:xlsx,xls,csv,bin', 'max:51200'],
        ], [
            'excel_file.required' => 'Debe seleccionar el archivo Excel General (.xlsx).',
            'excel_file.mimes' => 'El archivo debe ser de formato .xlsx o .xls.',
            'excel_file.max' => 'El archivo no puede exceder los 50MB.',
        ]);

        $file = $request->file('excel_file');
        $spreadsheet = $auditService->annotateExcelGeneralForCatalogAudit($file->getRealPath());
        $baseName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) ?: 'excel_general';
        $fileName = "{$baseName}_OBSERVADO_" . now()->format('Y-m-d') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
