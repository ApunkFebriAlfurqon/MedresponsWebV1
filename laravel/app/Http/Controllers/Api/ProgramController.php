<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Program;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProgramController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => array_map(
                static function (array $program): array {
                    $program['image_url'] = isset($program['image'])
                        ? asset('storage/'.$program['image'])
                        : null;

                    return $program;
                },
                Program::query()->orderBy('id')->get()->toArray(),
            ),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'deskripsi' => ['required', 'string'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:2048'],
        ]);

        $imagePath = null;

        try {
            if ($request->hasFile('image')) {
                $imagePath = $request->file('image')->store('programs', 'public');
                if (!\is_string($imagePath)) {
                    return response()->json(['message' => 'Gambar program gagal disimpan.'], 500);
                }
                $validated['image'] = $imagePath;
            }

            $program = Program::create($validated);
        } catch (Throwable $exception) {
            if ($imagePath !== null) {
                Storage::disk('public')->delete($imagePath);
            }

            throw $exception;
        }

        return response()->json([
            'message' => 'Program berhasil dibuat.',
            'data' => $this->programData($program),
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Program $program): JsonResponse
    {
        return response()->json(['data' => $this->programData($program)]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Program $program): JsonResponse
    {
        $validated = $request->validate([
            'nama' => [$request->isMethod('put') ? 'required' : 'sometimes', 'string', 'max:100'],
            'deskripsi' => [$request->isMethod('put') ? 'required' : 'sometimes', 'string'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:2048'],
        ]);

        $previousImagePath = $program->getAttribute('image');
        $newImagePath = null;
        $imageWasCleared = \array_key_exists('image', $validated)
            && $validated['image'] === null
            && !$request->hasFile('image');

        try {
            if ($request->hasFile('image')) {
                $newImagePath = $request->file('image')->store('programs', 'public');
                if (!\is_string($newImagePath)) {
                    return response()->json(['message' => 'Gambar program gagal disimpan.'], 500);
                }
                $validated['image'] = $newImagePath;
            }

            $program->fill($validated)->save();
        } catch (Throwable $exception) {
            if ($newImagePath !== null) {
                Storage::disk('public')->delete($newImagePath);
            }

            throw $exception;
        }

        if (($newImagePath !== null || $imageWasCleared) && \is_string($previousImagePath)) {
            Storage::disk('public')->delete($previousImagePath);
        }

        return response()->json([
            'message' => 'Program berhasil diperbarui.',
            'data' => $this->programData($program->refresh()),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Program $program): JsonResponse
    {
        $imagePath = $program->getAttribute('image');
        $program->delete();

        if (\is_string($imagePath)) {
            Storage::disk('public')->delete($imagePath);
        }

        return response()->json(['message' => 'Program berhasil dihapus.']);
    }

    /** @return array<string, mixed> */
    private function programData(Program $program): array
    {
        $data = $program->toArray();
        $imagePath = $program->getAttribute('image');
        $data['image_url'] = \is_string($imagePath)
            ? asset('storage/'.$imagePath)
            : null;

        return $data;
    }
}
