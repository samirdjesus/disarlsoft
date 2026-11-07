<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Marca;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;

class MarcaController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Marca::orderBy('nombre_marca')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nombre_marca' => 'required|string|max:100|unique:marcas,nombre_marca',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $marca = Marca::create($validator->validated());
        return response()->json($marca, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $marca = Marca::find($id);
        if (!$marca) {
            return response()->json(['message' => 'Marca no encontrada'], 404);
        }

        $validator = Validator::make($request->all(), [
            'nombre_marca' => 'required|string|max:100|unique:marcas,nombre_marca,' . $id . ',id_marcas',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $marca->update($validator->validated());
        return response()->json($marca);
    }

    public function destroy(int $id): JsonResponse
    {
        $marca = Marca::find($id);
        if (!$marca) {
            return response()->json(['message' => 'Marca no encontrada'], 404);
        }

        try {
            $marca->delete();
        } catch (QueryException $e) {
            // 23503 = llave foránea: hay productos que usan esta marca
            if ($e->getCode() === '23503') {
                return response()->json(['message' => 'No se puede eliminar: hay productos con esta marca. Cámbiales la marca primero.'], 422);
            }
            throw $e;
        }

        return response()->json(['message' => 'Marca eliminada correctamente']);
    }
}