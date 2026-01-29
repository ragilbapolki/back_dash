<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class UserPermissionController extends Controller
{
    /**
     * Get all users with their permissions count
     */
    public function getUsers(Request $request)
    {
        try {
            $query = User::select('id', 'name', 'email', 'created_at', 'updated_at')
                ->with(['directPermissions']) // Load direct permissions
                ->orderBy('name');

            if ($request->has('search') && $request->search) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
                });
            }

            $users = $query->get()->map(function($user) {
                // ✅ Hitung dari permission_user
                $user->permissions_count = $user->directPermissions()
                    ->wherePivot('granted', true)
                    ->count();

                // Hapus relation dari response
                unset($user->directPermissions);

                return $user;
            });

            return response()->json([
                'success' => true,
                'data' => $users,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch users: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get all available permissions grouped by module
     */
    public function getPermissions()
    {
        try {
            $permissions = Permission::select('id', 'name', 'display_name', 'description', 'module')
                ->orderBy('module')
                ->orderBy('name')
                ->get()
                ->map(function($permission) {
                    return [
                        'id' => $permission->name, // ← UBAH: gunakan name sebagai ID
                        'name' => $permission->name,
                        'display_name' => $permission->display_name,
                        'description' => $permission->description,
                        'module' => $permission->module,
                    ];
                });

            return response()->json([
                'success' => true,
                'data' => $permissions,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch permissions',
            ], 500);
        }
    }

    /**
     * Get all available roles
     */
    public function getRoles()
    {
        try {
            $roles = Role::select('id', 'name', 'display_name', 'description')
                ->with('permissions:id,name,display_name,module')
                ->orderBy('name')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $roles,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch roles',
            ], 500);
        }
    }

    /**
     * Get user's roles and their permissions
     */
    public function getUserRolesAndPermissions($userId)
    {
        try {
            $user = User::with(['roles.permissions'])->findOrFail($userId);

            // Collect all unique permissions from all roles
            $allPermissions = collect();
            foreach ($user->roles as $role) {
                $allPermissions = $allPermissions->merge($role->permissions);
            }

            // Remove duplicates
            $uniquePermissions = $allPermissions->unique('id')->values();

            return response()->json([
                'success' => true,
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                    ],
                    'roles' => $user->roles,
                    'permissions' => $uniquePermissions,
                ],
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch user data',
            ], 404);
        }
    }

    /**
     * Get permissions for a specific user (from their roles)
     */
    public function getUserPermissions($userId)
    {
        try {
            $user = User::findOrFail($userId);

            // ✅ Ambil dari permission_user (direct permissions)
            $permissions = $user->directPermissions()
                ->wherePivot('granted', true)
                ->get()
                ->map(function($permission) {
                    return [
                        'id' => $permission->name, //gunakan name sebagai id
                        'name' => $permission->name,
                        'display_name' => $permission->display_name,
                        'module' => $permission->module,
                    ];
                });

            return response()->json([
                'success' => true,
                'data' => $permissions->values(),
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch user permissions',
            ], 404);
        }
    }

    /**
     * Update user roles (which determines their permissions)
     */
    public function updateUserRoles(Request $request, $userId)
    {
        $validator = Validator::make($request->all(), [
            'role_ids' => 'required|array',
            'role_ids.*' => 'exists:roles,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $user = User::findOrFail($userId);

            DB::beginTransaction();

            // Sync roles (this will update user_role table)
            $user->roles()->sync($request->role_ids);

            DB::commit();

            // Get updated roles with permissions
            $user->load(['roles.permissions']);

            // Collect all unique permissions
            $allPermissions = collect();
            foreach ($user->roles as $role) {
                $allPermissions = $allPermissions->merge($role->permissions);
            }
            $uniquePermissions = $allPermissions->unique('id')->values();

            return response()->json([
                'success' => true,
                'message' => 'User roles updated successfully',
                'data' => [
                    'roles' => $user->roles,
                    'permissions' => $uniquePermissions,
                ],
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update roles: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Create custom permission assignment for user by creating a custom role
     * This allows fine-grained permission control
     */
    public function updateUserPermissions(Request $request, $userId)
    {
        $validator = Validator::make($request->all(), [
            'permission_ids' => 'required|array',
            'permission_ids.*' => 'string', // permission names
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $user = User::findOrFail($userId);

            DB::beginTransaction();

            // Convert permission names to IDs
            $permissions = Permission::whereIn('name', $request->permission_ids)->get();

            if ($permissions->count() !== count($request->permission_ids)) {
                throw new \Exception('Some permissions not found');
            }

            // ✅ Prepare sync data dengan granted = true
            $syncData = [];
            foreach ($permissions as $permission) {
                $syncData[$permission->id] = ['granted' => true];
            }

            // ✅ SYNC langsung ke permission_user table
            // Ini akan:
            // - Tambah permission yang baru dicentang
            // - Hapus permission yang di-uncheck
            $user->directPermissions()->sync($syncData);

            DB::commit();

            // Reload permissions
            $user->load('directPermissions');

            return response()->json([
                'success' => true,
                'message' => 'User permissions updated successfully',
                'data' => [
                    'permissions' => $user->directPermissions()
                        ->wherePivot('granted', true)
                        ->pluck('name')
                        ->toArray(),
                ],
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update permissions: ' . $e->getMessage(),
            ], 500);
        }
    }
    /**
     * Batch update multiple users' roles
     */
    public function batchUpdateRoles(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'updates' => 'required|array',
            'updates.*.user_id' => 'required|exists:users,id',
            'updates.*.role_ids' => 'required|array',
            'updates.*.role_ids.*' => 'exists:roles,id',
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

            $results = [];
            foreach ($request->updates as $update) {
                $user = User::findOrFail($update['user_id']);
                $user->roles()->sync($update['role_ids']);

                $user->load('roles');
                $results[] = [
                    'user_id' => $user->id,
                    'user_name' => $user->name,
                    'roles_count' => count($update['role_ids']),
                ];
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Batch update completed successfully',
                'data' => $results,
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to batch update: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get permission statistics
     */
    public function getPermissionStats()
    {
        try {
            $stats = [
                'total_users' => User::count(),
                'total_permissions' => Permission::count(),
                'total_roles' => Role::count(),
                'users_with_roles' => User::has('roles')->count(),
                'modules' => Permission::select('module')
                    ->distinct()
                    ->pluck('module')
                    ->toArray(),
            ];

            return response()->json([
                'success' => true,
                'data' => $stats,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch statistics',
            ], 500);
        }
    }

    /**
     * Clone roles from one user to another
     */
    public function cloneRoles(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'source_user_id' => 'required|exists:users,id',
            'target_user_id' => 'required|exists:users,id|different:source_user_id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $sourceUser = User::with('roles')->findOrFail($request->source_user_id);
            $targetUser = User::findOrFail($request->target_user_id);

            DB::beginTransaction();

            // Get source user's role IDs
            $roleIds = $sourceUser->roles->pluck('id')->toArray();

            // Apply to target user
            $targetUser->roles()->sync($roleIds);

            DB::commit();

            // Load updated data
            $targetUser->load('roles');

            return response()->json([
                'success' => true,
                'message' => "Roles cloned from {$sourceUser->name} to {$targetUser->name}",
                'data' => [
                    'roles_count' => count($roleIds),
                    'roles' => $targetUser->roles,
                ],
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to clone roles: ' . $e->getMessage(),
            ], 500);
        }
    }
}
