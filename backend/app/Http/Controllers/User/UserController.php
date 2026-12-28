<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Throwable;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $users = User::query()
            ->with(['roles', 'branch'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('surname', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'users' => $users->map(fn (User $user): array => $this->userPayload($user)),
        ]);
    }

    public function getRoles(): JsonResponse
    {
        return response()->json([
            'roles' => Role::query()
                ->where('guard_name', 'api')
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $role = Role::query()
            ->where('guard_name', 'api')
            ->findOrFail($validated['role_id']);
        $avatarPath = $this->storeAvatar($request);
        $attributes = Arr::only($validated, ['name', 'surname', 'email', 'password', 'state', 'branch_id']);
        if (array_key_exists('branch_id', $attributes) && ($attributes['branch_id'] === '' || $attributes['branch_id'] === null)) {
            $attributes['branch_id'] = null;
        }

        if ($avatarPath !== null) {
            $attributes['avatar'] = $avatarPath;
        }

        $user = DB::transaction(function () use ($attributes, $role): User {
            $user = User::create($attributes);
            $user->syncRoles([$role]);

            return $user->load(['roles', 'branch']);
        });

        return response()->json([
            'message' => 'Usuario creado exitosamente',
            'user' => $this->userPayload($user),
        ]);
    }

    public function update(UpdateUserRequest $request, string $id): JsonResponse
    {
        $user = User::query()->with(['roles', 'branch'])->findOrFail($id);
        $validated = $request->validated();
        $role = Role::query()
            ->where('guard_name', 'api')
            ->findOrFail($validated['role_id']);
        $avatarPath = $this->storeAvatar($request);
        $oldAvatarPath = $user->avatar;
        $attributes = Arr::only(
            $validated,
            ['name', 'surname', 'email', 'password', 'state', 'branch_id'],
        );
        if (array_key_exists('branch_id', $attributes) && ($attributes['branch_id'] === '' || $attributes['branch_id'] === null)) {
            $attributes['branch_id'] = null;
        }

        if (($attributes['password'] ?? null) === null) {
            unset($attributes['password']);
        }

        if ($avatarPath !== null) {
            $attributes['avatar'] = $avatarPath;
        }

        try {
            $user = DB::transaction(function () use ($user, $attributes, $role): User {
                $user->fill($attributes);
                $user->save();
                $user->syncRoles([$role]);

                return $user->load(['roles', 'branch']);
            });
        } catch (Throwable $exception) {
            if ($avatarPath !== null && ! Storage::disk('public')->delete($avatarPath)) {
                logger()->warning('Could not remove an uploaded avatar after a failed user update.', [
                    'path' => $avatarPath,
                ]);
            }

            throw $exception;
        }

        if (
            $avatarPath !== null
            && $oldAvatarPath !== null
            && ! Storage::disk('public')->delete($oldAvatarPath)
        ) {
            logger()->warning('Could not remove the previous user avatar.', [
                'user_id' => $user->id,
                'path' => $oldAvatarPath,
            ]);
        }

        return response()->json([
            'message' => 'Usuario actualizado exitosamente',
            'user' => $this->userPayload($user),
        ]);
    }

    public function destroy(string $id): JsonResponse
    {
        $user = User::findOrFail($id);
        $user->delete();

        return response()->json([
            'message' => 'Usuario eliminado exitosamente',
        ]);
    }

    private function storeAvatar(Request $request): ?string
    {
        if (! $request->hasFile('imagen')) {
            return null;
        }

        $path = $request->file('imagen')->store('users', 'public');

        if ($path === false) {
            throw new RuntimeException('No se pudo guardar la imagen del usuario.');
        }

        return $path;
    }

    private function userPayload(User $user): array
    {
        $role = $user->roles->first();

        return [
            'id' => $user->id,
            'name' => $user->name,
            'surname' => $user->surname,
            'full_name' => trim($user->name . ' ' . $user->surname),
            'email' => $user->email,
            'avatar' => $user->avatar
                ? rtrim(config('app.url'), '/') . '/storage/' . $user->avatar
                : null,
            'created_at' => $user->created_at->format('Y/m/d H:i:s'),
            'state' => $user->state,
            'branch_id' => $user->branch_id,
            'branch' => $user->branch ? [
                'id' => $user->branch->id,
                'name' => $user->branch->name,
                'code' => $user->branch->code,
                'type' => $user->branch->type,
                'currency' => $user->branch->currency,
            ] : null,
            'role_id' => $role?->id,
            'role' => $role ? [
                'id' => $role->id,
                'name' => $role->name,
            ] : null,
        ];
    }
}
