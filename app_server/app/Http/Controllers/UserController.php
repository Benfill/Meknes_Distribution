<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{

    function index(): \Illuminate\Http\JsonResponse
    {
        $users = User::where('is_deleted', 'no')
            ->with('roles')
            ->get();
        $response = [
            'status' => 'success',
            'users' => $users
        ];
        return response()->json($response);
    }

    function store(Request $request): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|max:255',
            'email' => 'required|email|unique:users',
            'password' => 'required|string|min:8'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $data = $request->only('name', 'email', 'password');
        $data['password'] = Hash::make($data['password']);

        $user = User::create($data);
        $user->assignRole('sub-admin');
        $user = User::with('roles')->where('id', $user->id)->first();
        $response = [
            'status' => 'success',
            'message' => 'User is created successfully.',
            'data' => [
                'user' => $user
            ]
        ];
        return response()->json($response);
    }

    function update(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        $currentUser = $request->user();
        $isSelf = $currentUser->id === (int) $id;
        $canManageRoles = $currentUser->can('update user role');

        abort_unless($isSelf || $canManageRoles, 403);

        $data = $request->only('name', 'email', 'password', 'role_id');
        $data['id'] = $id;
        $validator = Validator::make($data, [
            'name' => 'required|max:255',
            'id' => 'required|numeric|exists:users',
            'role_id' => 'required|numeric|exists:roles,id',
            'email' => [
                'email',
                'max:255',
                Rule::unique('users')->ignore($id)
            ]
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        $user = User::find($id);
        if (!$canManageRoles && !$user->roles->contains('id', (int) $data['role_id'])) {
            abort(403, 'Only an admin can change a role.');
        }

        if ($user['is_deleted'] === 'yes') {
            return response()->json([
                'errors' => "You Can't Update User Who Is Archived"
            ], 422);
        }

        if (isset($data['password'])) {
            $validator = Validator::make(['password' => $data['password']], [
                'password' => 'required|string|min:8'
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data['password'] = Hash::make($data['password']);
            $user->password = $data['password'];
            $this->revokeOtherTokens($user, $currentUser);
        }

        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->save();
        $this->assignRoleToUser($user, (int) $data['role_id']);
        $user = User::with('roles')->where('id', $id)->first();
        $response = [
            'status' => 'success',
            'message' => 'User is updated successfully.',
            'data' => [
                'user' => $user
            ]
        ];
        return response()->json($response);
    }

    function destroy(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        abort_if($request->user()->id === (int) $id, 422, 'You cannot delete your own account.');

        $user = User::findOrFail($id);
        $user->tokens()->delete();
        $user->delete();
        return response()->json([
            'status' => 'success',
            'message' => 'User has been deleted successfully'
        ]);
    }

    function softDelete(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        $validator = validator(['id' => $id], [
            'id' => ['required', 'numeric', 'exists:users,id', Rule::notIn([$request->user()->id])]
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        $user = User::find($id);
        $user->is_deleted = 'yes';
        $user->save();
        $user->tokens()->delete();
        return response()->json([
            'status' => 'success',
            'message' => 'User Moved to the Archive Successfully',
        ]);
    }

    function assignRole(Request $request): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|numeric|exists:users,id',
            'role_id' => 'required|numeric|exists:roles,id'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = User::find($request->user_id);
        $this->assignRoleToUser($user, (int) $request->role_id);

        return response()->json([
            'status' => 'success',
            'message' => 'Role is updated successfully.',
            'data' => ['user' => $user->load('roles')]
        ]);
    }

    private function assignRoleToUser(User $user, int $roleId): void
    {
        $user->syncRoles([Role::findById($roleId, 'api')]);
    }

    private function revokeOtherTokens(User $user, User $currentUser): void
    {
        $user->tokens()
            ->when($user->is($currentUser), fn ($query) => $query->where('id', '!=', $currentUser->token()->id))
            ->delete();
    }

    function createUserPicture(Request $request): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|numeric|exists:users,id',
            'picture' => 'required|file|mimes:jpg,png,jpeg',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        abort_unless(
            $request->user()->id === (int) $request['user_id'] || $request->user()->can('update user role'),
            403
        );

        $path = $request->file('picture')->store('users/picture', 'public');
        $user = User::with('roles')
            ->where('id', $request['user_id'])
            ->first();
        $user->clearMediaCollection('user_picture');
        $user->addMedia(Storage::disk('public')->path($path))->toMediaCollection('user_picture', 'public');
        $mediaItems = $user->getMedia('user_picture');
        $publicUrl = $mediaItems[0]->getUrl();
        $user->picture = $publicUrl;
        $user->save();

        $response = [
            'status' => 'success',
            'message' => "User's picture is changed successfully.",
            'data' => [
                'user' => $user
            ]
        ];
        return response()->json($response);
    }
}
