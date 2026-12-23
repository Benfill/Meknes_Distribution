<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientFile;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ArchiveController extends Controller
{
    /** Categories the app can restore. Never build a table name from the request. */
    private const RESTORABLE = [
        'clients' => Client::class,
        'clientFiles' => ClientFile::class,
        'products' => Product::class,
        'suppliers' => Supplier::class,
        'users' => User::class,
    ];

    function index(Request $request): \Illuminate\Http\JsonResponse
    {
        $response = [
            'status' => 'success',
            "clients" => Client::where('is_deleted', 'yes')->get(),
            "clientFiles" => ClientFile::where('is_deleted', 'yes')->get(),
            "products" => Product::where('is_deleted', 'yes')->get(),
            "suppliers" => Supplier::where('is_deleted', 'yes')->get(),
            "users" => $request->user()->can('user list') ? User::where('is_deleted', 'yes')->get() : []
        ];

        return response()->json($response);
    }

    function restore(Request $request): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|numeric',
            'category' => ['required', 'string', Rule::in(array_keys(self::RESTORABLE))],
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        if ($request->category === 'users') {
            abort_unless($request->user()->can('delete user'), 403);
        }

        $item = self::RESTORABLE[$request->category]::findOrFail($request->id);
        $item->is_deleted = 'no';
        $item->save();

        Cache::forget(Str::snake($request->category));
        Cache::forget('client_files');

        $response = [
            'status' => 'success',
            "message" => 'Item Restored Successfully'
        ];

        return response()->json($response);
    }
}
