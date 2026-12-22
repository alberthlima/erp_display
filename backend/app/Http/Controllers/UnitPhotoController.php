<?php

namespace App\Http\Controllers;

use App\Models\InventoryUnit;
use App\Models\UnitPhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UnitPhotoController extends Controller
{
    public function index(InventoryUnit $inventory_unit): JsonResponse
    {
        $photos = $inventory_unit->photos()->with('uploader:id,name,surname')->get();

        return response()->json([
            'data' => $photos,
        ]);
    }

    public function store(Request $request, InventoryUnit $inventory_unit): JsonResponse
    {
        $data = $request->validate([
            'photo' => ['required', 'image', 'max:6144'], // Hasta 6MB
            'stage' => ['sometimes', 'string', 'in:RECEPCION,TESTEO,INCIDENCIA'],
            'caption' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $path = $request->file('photo')->store('unit_photos', 'public');

        $photo = UnitPhoto::create([
            'inventory_unit_id' => $inventory_unit->id,
            'batch_id' => $inventory_unit->batch_id,
            'stage' => $data['stage'] ?? 'TESTEO',
            'path' => $path,
            'caption' => $data['caption'] ?? null,
            'uploaded_by' => auth()->id(),
        ]);

        $photo->load('uploader:id,name,surname');

        return response()->json([
            'message' => 'Fotografía guardada correctamente.',
            'data' => $photo,
        ], 201);
    }
}
