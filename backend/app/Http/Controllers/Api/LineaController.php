<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Linea;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;

class LineaController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Linea::orderBy('nombre_linea')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nombre_linea' => 'required|string|max:100|unique:linea,nombre_linea',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $linea = Linea::create($validator->validated());
        return response()->json($linea, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $linea = Linea::find($id);
        if (!$linea) {
            return response()->json(['message' => 'Línea no encontrada'], 404);
        }

        $validator = Validator::make($request->all(), [
            'nombre_linea' => 'required|string|max:100|unique:linea,nombre_linea,' . $id . ',id_linea',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $linea->update($validator->validated());
        return response()->json($linea);
    }

    public function destroy(int $id): JsonResponse
    {
        $linea = Linea::find($id);
        if (!$linea) {
            return response()->json(['message' => 'Línea no encontrada'], 404);
        }

        try {
            $linea->delete();
        } catch (QueryException $e) {
            // 23503 = llave foránea: hay productos que usan esta línea
            if ($e->getCode() === '23503') {
                return response()->json(['message' => 'No se puede eliminar: hay productos en esta línea. Cámbiales la línea primero.'], 422);
            }
            throw $e;
        }

        return response()->json(['message' => 'Línea eliminada correctamente']);
    }
}