<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

abstract class BasePolicy
{
    protected static string $model;

    protected static function subject(): string
    {
        return Str::snake(class_basename(static::$model));
    }

    protected static function allows(User $user, string $ability): bool
    {
        return $user->can(Str::snake($ability).'_'.static::subject());
    }

    public function viewAny(User $user): bool { return static::allows($user, __FUNCTION__); }
    public function view(User $user, Model $model): bool { return static::allows($user, __FUNCTION__); }
    public function create(User $user): bool { return static::allows($user, __FUNCTION__); }
    public function update(User $user, Model $model): bool { return static::allows($user, __FUNCTION__); }
    public function delete(User $user, Model $model): bool { return static::allows($user, __FUNCTION__); }
    public function deleteAny(User $user): bool { return static::allows($user, __FUNCTION__); }
    public function restore(User $user, Model $model): bool { return static::allows($user, __FUNCTION__); }
    public function restoreAny(User $user): bool { return static::allows($user, __FUNCTION__); }
    public function forceDelete(User $user, Model $model): bool { return static::allows($user, __FUNCTION__); }
    public function forceDeleteAny(User $user): bool { return static::allows($user, __FUNCTION__); }
    public function replicate(User $user, Model $model): bool { return static::allows($user, __FUNCTION__); }
    public function reorder(User $user): bool { return static::allows($user, __FUNCTION__); }
}
