<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable implements FilamentUser, HasAvatar, HasLocalePreference, MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * Soft-delete unique key suffix so MySQL unique(email)/unique(username)
     * stay intact while freeing values for re-registration / restore.
     */
    public const SOFT_DELETE_EMAIL_SUFFIX = '__deleted_';

    public const SOFT_DELETE_USERNAME_SUFFIX = '__deleted_';

    protected static function booted(): void
    {
        static::deleting(function (User $user) {
            if ($user->isForceDeleting()) {
                return;
            }

            $email = $user->email;
            $username = $user->username;

            if (is_string($email) && $email !== '' && ! str_contains($email, self::SOFT_DELETE_EMAIL_SUFFIX)) {
                $user->email = $email.self::SOFT_DELETE_EMAIL_SUFFIX.$user->id;
            }

            if (is_string($username) && $username !== '' && ! str_contains($username, self::SOFT_DELETE_USERNAME_SUFFIX)) {
                $user->username = $username.self::SOFT_DELETE_USERNAME_SUFFIX.$user->id;
            }

            if ($user->isDirty(['email', 'username'])) {
                $user->saveQuietly();
            }
        });

        static::restoring(function (User $user) {
            if (is_string($user->email) && str_contains($user->email, self::SOFT_DELETE_EMAIL_SUFFIX.$user->id)) {
                $user->email = str_replace(self::SOFT_DELETE_EMAIL_SUFFIX.$user->id, '', $user->email);
            }

            if (is_string($user->username) && str_contains($user->username, self::SOFT_DELETE_USERNAME_SUFFIX.$user->id)) {
                $user->username = str_replace(self::SOFT_DELETE_USERNAME_SUFFIX.$user->id, '', $user->username);
            }
        });
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'surname',
        'username',
        'business_name',
        'email',
        'email_verified_at',
        'password',
        'avatar_url',
        'default_payment_method',
        'stripe_customer_id',
        'user_type',
        'locale',
        'followers_count',
        'following_count',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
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

    public function profile()
    {
        return $this->hasOne(UserProfile::class);
    }

    /**
     * Get all profile media for this user
     */
    public function profileMedia()
    {
        return $this->hasMany(ProfileMedia::class)->ordered();
    }

    /**
     * Get active profile media for this user
     */
    public function activeProfileMedia()
    {
        return $this->hasMany(ProfileMedia::class)->active()->ordered();
    }

    // For checking if the user is a provider
    public function isProvider()
    {
        return $this->profile && $this->profile->is_provider;
    }

    public function getUserTypeLabelAttribute()
    {
        $types = [
            1 => 'Admin',
            2 => 'Customer',
            3 => 'Professional',
        ];

        return $types[$this->user_type] ?? 'Unknown';
    }

    public function gigs()
    {
        return $this->hasMany(Gig::class);
    }

    /**
     * Get all services for this user
     */
    public function services()
    {
        return $this->hasMany(Service::class);
    }

    /**
     * Get the reviews written by this user
     */
    public function gigReviews()
    {
        return $this->hasMany(GigReview::class);
    }

    /**
     * Get profile reviews received by this user (as the profile owner)
     */
    public function profileReviews()
    {
        return $this->hasMany(ProfileReview::class, 'profile_user_id');
    }

    /**
     * Get profile reviews written by this user (as the reviewer)
     */
    public function writtenProfileReviews()
    {
        return $this->hasMany(ProfileReview::class, 'reviewer_id');
    }

    /**
     * Get the gigs saved by this user
     */
    public function savedGigs()
    {
        return $this->belongsToMany(Gig::class, 'gig_saves')
            ->withTimestamps();
    }

    /**
     * Get all saves by this user
     */
    public function gigSaves()
    {
        return $this->hasMany(GigSave::class);
    }

    /**
     * Get all shares by this user
     */
    public function gigShares()
    {
        return $this->hasMany(GigShare::class);
    }

    public function userSubcategories()
    {
        return $this->hasMany(UserSubcategory::class);
    }

    public function subcategories()
    {
        return $this->belongsToMany(Subcategory::class, 'user_subcategories')
            ->withPivot('priority')
            ->withTimestamps();
    }

    // Followers & Following Relationships
    public function followers()
    {
        return $this->belongsToMany(User::class, 'followers', 'following_id', 'follower_id')
            ->withTimestamps();
    }

    public function following()
    {
        return $this->belongsToMany(User::class, 'followers', 'follower_id', 'following_id')
            ->withTimestamps();
    }

    public function isFollowing(User $user)
    {
        return $this->following()->where('following_id', $user->id)->exists();
    }

    /**
     * Get a user's follower count from the pivot table.
     * Falls back to the authenticated user. Returns 0 for guests.
     */
    public static function followersCount(?int $userId = null): int
    {
        $resolvedUserId = $userId ?? Auth::id();
        if (! $resolvedUserId) {
            return 0;
        }

        return (int) DB::table('followers')
            ->join('users as follower_users', function ($join) {
                $join->on('follower_users.id', '=', 'followers.follower_id')
                    ->whereNull('follower_users.deleted_at');
            })
            ->where('followers.following_id', $resolvedUserId)
            ->count();
    }

    /**
     * Get a user's following count from the pivot table.
     * Falls back to the authenticated user. Returns 0 for guests.
     */
    public static function followingCount(?int $userId = null): int
    {
        $resolvedUserId = $userId ?? Auth::id();
        if (! $resolvedUserId) {
            return 0;
        }

        return (int) DB::table('followers')
            ->join('users as following_users', function ($join) {
                $join->on('following_users.id', '=', 'followers.following_id')
                    ->whereNull('following_users.deleted_at');
            })
            ->where('followers.follower_id', $resolvedUserId)
            ->count();
    }

    public function preferredLocale(): string
    {
        $locale = $this->locale ?: app()->getLocale();

        return in_array($locale, ['en', 'it'], true) ? $locale : 'en';
    }

    // Notifications Relationships
    public function notifications()
    {
        return $this->hasMany(Notification::class)->latest();
    }

    public function unreadNotifications()
    {
        return $this->hasMany(Notification::class)->whereNull('read_at');
    }

    // Chat Relationships
    public function chatRooms()
    {
        return $this->hasMany(ChatRoom::class, 'sender_id')
            ->orWhere('receiver_id', $this->id);
    }

    public function chatMessages()
    {
        return $this->hasMany(ChatMessage::class, 'sender_id');
    }

    // Appointment Relationships
    public function clientAppointments()
    {
        return $this->hasMany(Appointment::class, 'client_id');
    }

    public function professionalAppointments()
    {
        return $this->hasMany(Appointment::class, 'professional_id');
    }

    public function googleCalendarConnection()
    {
        return $this->hasOne(GoogleCalendarConnection::class, 'professional_id');
    }

    public function cancellationTracking()
    {
        return $this->hasMany(ClientCancellationTracking::class, 'client_id');
    }

    // Helper Methods
    public function getInitialsAttribute()
    {
        $firstInitial = $this->name ? strtoupper(substr($this->name, 0, 1)) : '';
        $lastInitial = $this->surname ? strtoupper(substr($this->surname, 0, 1)) : '';

        return $firstInitial.$lastInitial;
    }

    public function isProfessional()
    {
        return $this->user_type === 3;
    }

    public function isCustomer()
    {
        return $this->user_type === 2;
    }

    public function isAdmin()
    {
        return $this->user_type === 1;
    }

    /**
     * Send the email verification notification.
     */
    public function sendEmailVerificationNotification()
    {
        // Send different notifications based on user type
        if ($this->user_type == 3) {
            // Professional/Seller
            $this->notify(new \App\Notifications\VerifyEmailProfessional);
        } else {
            // Customer (user_type == 2)
            $this->notify(new \App\Notifications\VerifyEmailCustomer);
        }
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return $this->avatar_url ? ('/storage/'.$this->avatar_url) : null;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        // Soft-deleted users cannot access Filament; only Admin (1) and Professional (3).
        if ($this->trashed()) {
            return false;
        }

        return in_array($this->user_type, [1, 3]);
    }
}
