<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function index()
    {
        return response()->json([
            'message' => 'All users'
        ]);
    }

    public function store(Request $request)
    {
        return response()->json([
            'message' => 'User created'
        ], 201);
    }

    public function show(string $id)
    {
        return response()->json([
            'message' => 'Single user',
            'id' => $id
        ]);
    }

    public function update(Request $request, string $id)
    {
        return response()->json([
            'message' => 'User updated',
            'id' => $id
        ]);
    }

    public function destroy(string $id)
    {
        return response()->json([
            'message' => 'User deleted',
            'id' => $id
        ]);
    }
}