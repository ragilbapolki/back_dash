<?php
// app/Http/Controllers/Api/KeycloakUserMappingController.php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\KeycloakUserMapping;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class KeycloakUserMappingController extends Controller
{
    /**
     * Display a listing of user mappings
     */
    public function index(Request $request)
    {
        try {
            $query = KeycloakUserMapping::with('user:id,name,email');

            // Search filter
            if ($request->has('search') && $request->search) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('keycloak_email', 'like', "%{$search}%")
                      ->orWhere('keycloak_username', 'like', "%{$search}%")
                      ->orWhere('keycloak_preferred_username', 'like', "%{$search}%");
                });
            }

            // Status filter
            if ($request->has('status') && $request->status) {
                $query->where('status', $request->status);
            }

            // Auto created filter
            if ($request->has('auto_created') && $request->auto_created !== '') {
                $query->where('auto_created', $request->auto_created === 'true');
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'created_at');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            // Pagination
            $perPage = $request->get('per_page', 20);
            $mappings = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $mappings->items(),
                'total' => $mappings->total(),
                'per_page' => $mappings->perPage(),
                'current_page' => $mappings->currentPage(),
                'last_page' => $mappings->lastPage(),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch user mappings: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified user mapping
     */
    public function show($id)
    {
        try {
            $mapping = KeycloakUserMapping::with('user')->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $mapping,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'User mapping not found',
            ], 404);
        }
    }

    /**
     * Store a newly created user mapping
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'keycloak_id' => 'required|string|unique:keycloak_user_mappings,keycloak_id',
            'keycloak_username' => 'nullable|string|max:255',
            'keycloak_email' => 'required|email|max:255',
            'keycloak_preferred_username' => 'nullable|string|max:255',
            'internal_user_id' => 'nullable|exists:users,id',
            'status' => 'nullable|in:active,inactive,suspended',
            'notes' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            DB::beginTransaction();

            $mapping = KeycloakUserMapping::create([
                'keycloak_id' => $request->keycloak_id,
                'keycloak_username' => $request->keycloak_username,
                'keycloak_email' => $request->keycloak_email,
                'keycloak_preferred_username' => $request->keycloak_preferred_username,
                'internal_user_id' => $request->internal_user_id,
                'status' => $request->status ?? 'active',
                'notes' => $request->notes,
                'auto_created' => false,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'User mapping created successfully',
                'data' => $mapping->load('user'),
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to create user mapping: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update the specified user mapping
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'keycloak_username' => 'nullable|string|max:255',
            'keycloak_email' => 'required|email|max:255',
            'keycloak_preferred_username' => 'nullable|string|max:255',
            'internal_user_id' => 'nullable|exists:users,id',
            'status' => 'nullable|in:active,inactive,suspended',
            'notes' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $mapping = KeycloakUserMapping::findOrFail($id);

            DB::beginTransaction();

            $mapping->update([
                'keycloak_username' => $request->keycloak_username,
                'keycloak_email' => $request->keycloak_email,
                'keycloak_preferred_username' => $request->keycloak_preferred_username,
                'internal_user_id' => $request->internal_user_id,
                'status' => $request->status ?? $mapping->status,
                'notes' => $request->notes,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'User mapping updated successfully',
                'data' => $mapping->load('user'),
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update user mapping: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified user mapping
     */
    public function destroy($id)
    {
        try {
            $mapping = KeycloakUserMapping::findOrFail($id);

            DB::beginTransaction();
            $mapping->delete();
            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'User mapping deleted successfully',
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete user mapping: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get list of internal users for mapping
     */
    public function getInternalUsers()
    {
        try {
            $users = User::select('id', 'name', 'email')
                ->orderBy('name')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $users,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch users',
            ], 500);
        }
    }

    /**
     * Sync user mapping with latest Keycloak data
     */
    public function sync($id)
    {
        try {
            $mapping = KeycloakUserMapping::findOrFail($id);

            // Update last_login_at
            $mapping->update([
                'last_login_at' => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'User mapping synced successfully',
                'data' => $mapping->load('user'),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to sync user mapping',
            ], 500);
        }
    }
}
