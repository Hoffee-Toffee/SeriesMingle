<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'firebase_uid',
        'google_id',
        'avatar',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Schedules are owned and shared by firebase_uid, so every account needs one, not only imported ones.
     * Deleting an account takes its schedules and memberships with it.
     */
    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            $user->firebase_uid ??= (string) Str::uuid();
        });

        static::deleting(function (User $user): void {
            $userUid = $user->firebase_uid ?? (string) $user->id;

            DB::table('project_members')->where('user_id', $userUid)->delete();
            Project::query()->where('user_id', $userUid)->delete();
        });
    }

    /**
     * Shut out whoever set this account up: used when its email address is proven to belong to someone else,
     * or may do.
     */
    public function revokeUnprovenAccess(): void
    {
        $this->forceFill(['password' => null, 'remember_token' => null])->save();
        DB::table('sessions')->where('user_id', $this->id)->delete();
    }

    /**
     * Projects owned by the user.
     */
    public function projects()
    {
        return $this->hasMany(Project::class, 'user_id', 'firebase_uid');
    }
}
