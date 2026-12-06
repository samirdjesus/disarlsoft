<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MotivoDevolucion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Motivos de devolución a proveedor. Se desactivan, no se borran (los usan devoluciones anteriores). */
class MotivoDevolucionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(MotivoDevolucion::query()
            ->when(! $request->boolean('incluir_inactivos'), fn ($q) => $q->where('activo', true))
            ->orderBy('nombre')
            ->get());
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge(['nombre' => trim((string) $request->nombre)]);
        $validator = Validator::make($request->all(), [
            'nombre' => 'required|string|min:3|max:100|unique:motivos_devolucion,nombre',
        ], ['nombre.unique' => 'Ya existe un motivo con ese nombre.']);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        return response()->json(MotivoDevolucion::create([...$validator->validated(), 'activo' => true]), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $motivo = MotivoDevolucion::find($id);
        abort_if(! $motivo, 404, 'Motivo no encontrado.');

        if ($request->has('nombre')) {
            $request->merge(['nombre' => trim((string) $request->nombre)]);
        }
        $validator = Validator::make($request->all(), [
            'nombre' => 'sometimes|required|string|min:3|max:100|unique:motivos_devolucion,nombre,'.$id.',id_motivo',
            'activo' => 'sometimes|required|boolean',
        ], ['nombre.unique' => 'Ya existe un motivo con ese nombre.']);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $motivo->update($validator->validated());

        return response()->json($motivo);
    }
}
