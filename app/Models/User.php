<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use NotificationChannels\WebPush\HasPushSubscriptions;
use App\Models\Student;
use App\Models\Supervisor;
use App\Models\Coordinator;
use App\Models\ProgramHead;
use App\Models\CooperatingTeacher;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasPushSubscriptions;

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function student()
    {
        return $this->hasOne(Student::class);
    }

    public function supervisor()
    {
        return $this->hasOne(Supervisor::class);
    }

    public function coordinator()
    {
        return $this->hasOne(Coordinator::class);
    }

    public function programHead()
    {
        return $this->hasOne(ProgramHead::class);
    }

    public function cooperatingTeacher()
    {
        return $this->hasOne(CooperatingTeacher::class);
    }

    public function supervisingTeacher()
    {
        return $this->hasOne(SupervisingTeacher::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Role switching
    |--------------------------------------------------------------------------
    | users.role is the role the account is using right now. The Admin can allow more roles
    | (user_roles); the account can then switch between them. Staff roles only.
    */

    /** The roles that can be combined on one account, with their names. */
    public const SWITCHABLE_ROLES = [
        'admin'               => 'Admin',
        'coordinator'         => 'Coordinator',
        'supervisor'          => 'Supervisor',
        'program_head'        => 'Program Head',
        'supervising_teacher' => 'Supervising Teacher',
    ];

    public function roleGrants()
    {
        return $this->hasMany(UserRole::class);
    }

    /** Every role this account may use (always includes the one in use). */
    public function authorizedRoles(): array
    {
        $roles = $this->roleGrants->pluck('role')->all();

        if (! in_array($this->role, $roles, true)) {
            $roles[] = $this->role;
        }

        // Only staff roles can be combined; anything else (a student, say) stays alone.
        if (! array_key_exists($this->role, self::SWITCHABLE_ROLES)) {
            return [$this->role];
        }

        $roles = array_values(array_filter($roles, fn ($r) => array_key_exists($r, self::SWITCHABLE_ROLES)));

        usort($roles, fn ($a, $b) => array_search($a, array_keys(self::SWITCHABLE_ROLES), true) <=> array_search($b, array_keys(self::SWITCHABLE_ROLES), true));

        return $roles;
    }

    public function hasMultipleRoles(): bool
    {
        return count($this->authorizedRoles()) > 1;
    }

    public function canSwitchTo(string $role): bool
    {
        return in_array($role, $this->authorizedRoles(), true);
    }

    /** Does the account have the profile (coordinator, supervisor...) that the role needs? */
    public function hasProfileFor(string $role): bool
    {
        return match ($role) {
            'admin'               => true,
            'coordinator'         => $this->coordinator()->exists(),
            'supervisor'          => $this->supervisor()->exists(),
            'program_head'        => $this->programHead()->exists(),
            'supervising_teacher' => $this->supervisingTeacher()->exists(),
            default               => false,
        };
    }

    public static function roleLabel(?string $role): string
    {
        return self::SWITCHABLE_ROLES[$role] ?? ucwords(str_replace('_', ' ', (string) $role));
    }

    /*
    |--------------------------------------------------------------------------
    | Role Helper Methods
    |--------------------------------------------------------------------------
    */

    public function isProgramHead(): bool
    {
        return $this->role === 'program_head';
    }

    public function isCooperatingTeacher(): bool
    {
        return $this->role === 'cooperating_teacher';
    }

    /*
    |--------------------------------------------------------------------------
    | Secretary Helper Methods
    |--------------------------------------------------------------------------
    */

    public function isSecretary(): bool
    {
        return $this->role === 'secretary';
    }

    public function isCoordinatorSecretary(): bool
    {
        return $this->role === 'secretary'
            && $this->secretary_type === 'coordinator';
    }

    public function isSupervisorSecretary(): bool
    {
        return $this->role === 'secretary'
            && $this->secretary_type === 'supervisor';
    }

    /*
    |--------------------------------------------------------------------------
    | Mass Assignable Fields
    |--------------------------------------------------------------------------
    */

    protected $fillable = [
        'name',
        'first_name',
        'last_name',
        'middle_name',
        'username',
        'email',
        'password',
        'role',
        'status',
        'mobile_number',
        'profile_photo',
        'must_change_password',
        'last_login_at',
        'secretary_type',
    ];

    /*
    |--------------------------------------------------------------------------
    | Hidden Fields
    |--------------------------------------------------------------------------
    */

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /*
    |--------------------------------------------------------------------------
    | Casts
    |--------------------------------------------------------------------------
    */

    protected function casts(): array
    {
        return [
            'email_verified_at'    => 'datetime',
            'password'             => 'hashed',
            'status'               => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at'        => 'datetime',
        ];
    }
}