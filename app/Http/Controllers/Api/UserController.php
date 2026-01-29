<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class UserController extends Controller
{
    /**
     * Get user info with roles and permissions
     */
    public function getInfo(Request $request)
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User not found'
            ], 404);
        }

        // Load relationships
        $user->load(['roles', 'permissions']);

        // Get all permissions
        $permissions = $user->getAllPermissions()->pluck('name')->toArray();
        $roles = $user->roles->pluck('name')->toArray();

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => $user->avatar,
                'phone' => $user->phone,
                'roles' => $roles,
                'permissions' => $permissions,
            ]
        ]);
    }

    /**
     * Get user menu based on permissions
     */
    public function getMenu(Request $request)
    {
        $user = $request->user();
        $permissions = $user->getAllPermissions()->pluck('name')->toArray();

        $menu = $this->buildMenu($permissions);

        return response()->json([
            'success' => true,
            'data' => $menu
        ]);
    }

    /**
     * Build menu structure based on permissions
     */
    private function buildMenu($permissions)
    {
        $menu = [];

        // Dashboard
        if (in_array('view.dashboard', $permissions)) {
            $menu[] = [
                'path' => '/admin/dashboard',
                'name' => 'Dashboard',
                'icon' => 'DataAnalysis',
                'meta' => [
                    'title' => 'Dashboard',
                    'keepAlive' => true,
                    'affix' => true,
                ]
            ];
        }

        // Marketing Dashboard
        if (in_array('view.marketing.maps', $permissions) ||
            in_array('view.marketing.pareto', $permissions) ||
            in_array('view.marketing.trend', $permissions)) {

            $marketingChildren = [];

            if (in_array('view.marketing.maps', $permissions)) {
                $marketingChildren[] = [
                    'path' => 'maps',
                    'name' => 'Maps',
                    'icon' => 'MapLocation',
                    'meta' => ['title' => 'Maps']
                ];
            }

            if (in_array('view.marketing.pareto', $permissions)) {
                $marketingChildren[] = [
                    'path' => 'pareto',
                    'name' => 'Pareto',
                    'icon' => 'Histogram',
                    'meta' => ['title' => 'Pareto'],
                    'children' => [
                        ['path' => 'area', 'name' => 'area', 'meta' => ['title' => 'Area']],
                        ['path' => 'rayon', 'name' => 'Rayon', 'meta' => ['title' => 'Rayon']],
                        ['path' => 'zona', 'name' => 'Zona', 'meta' => ['title' => 'Zona']],
                    ]
                ];
            }

            if (in_array('view.marketing.trend', $permissions)) {
                $marketingChildren[] = [
                    'path' => 'trend',
                    'name' => 'Trend',
                    'icon' => 'DataLine',
                    'meta' => ['title' => 'Trend']
                ];
            }

            $menu[] = [
                'path' => '/dashboard/marketing',
                'name' => 'Marketing',
                'icon' => 'Grape',
                'meta' => ['title' => 'Marketing'],
                'children' => $marketingChildren
            ];
        }

        // Categories
        if (in_array('view.categories', $permissions)) {
            $menu[] = [
                'path' => '/admin/categories',
                'name' => 'Categories',
                'icon' => 'Grid',
                'meta' => ['title' => 'Categories'],
                'children' => [
                    [
                        'path' => 'list',
                        'name' => 'CategoryList',
                        'meta' => ['title' => 'Kategori']
                    ]
                ]
            ];
        }

        // Modules
        if (in_array('view.modules', $permissions)) {
            $menu[] = [
                'path' => '/admin/module',
                'name' => 'Modules',
                'icon' => 'Grape',
                'meta' => ['title' => 'Modules'],
                'children' => [
                    [
                        'path' => 'list',
                        'name' => 'ModuleList',
                        'meta' => ['title' => 'Modul']
                    ]
                ]
            ];
        }

        // Divisions
        if (in_array('view.divisions', $permissions)) {
            $menu[] = [
                'path' => '/admin/divisi',
                'name' => 'Division',
                'icon' => 'OfficeBuilding',
                'meta' => ['title' => 'Division'],
                'children' => [
                    [
                        'path' => 'list',
                        'name' => 'DivisionList',
                        'meta' => ['title' => 'Divisi / Departemen']
                    ]
                ]
            ];
        }

        // Users
        if (in_array('view.users', $permissions)) {
            $menu[] = [
                'path' => '/admin/users',
                'name' => 'Users',
                'icon' => 'User',
                'meta' => ['title' => 'Users'],
                'children' => [
                    [
                        'path' => 'list',
                        'name' => 'UserList',
                        'meta' => ['title' => 'Users']
                    ]
                ]
            ];
        }

        // Articles
        if (in_array('view.articles', $permissions)) {
            $menu[] = [
                'path' => '/admin/articles',
                'name' => 'Articles',
                'icon' => 'DocumentCopy',
                'meta' => ['title' => 'Articles'],
                'children' => [
                    [
                        'path' => 'list',
                        'name' => 'AdminArticleList',
                        'meta' => ['title' => 'Article List']
                    ]
                ]
            ];
        }

        return $menu;
    }
}
