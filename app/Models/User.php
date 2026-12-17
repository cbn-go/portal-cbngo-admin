<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Support\SetebanSitePermissions;
use Database\Factories\UserFactory;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property string|null $email
 * @property string|null $cpf
 * @property Carbon|null $email_verified_at
 * @property string|null $password
 * @property UserRole $role
 * @property bool $can_access_seteban_inscricoes
 * @property bool $can_access_seteban_site
 * @property int|null $church_id
 * @property bool $is_active
 * @property bool $must_set_password
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class User extends Authenticatable implements FilamentUser, HasAvatar
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'cpf',
        'password',
        'role',
        'can_access_seteban_inscricoes',
        'can_access_seteban_site',
        'church_id',
        'is_active',
        'must_set_password',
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
            'role' => UserRole::class,
            'can_access_seteban_inscricoes' => 'boolean',
            'can_access_seteban_site' => 'boolean',
            'church_id' => 'integer',
            'is_active' => 'boolean',
            'must_set_password' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Church, $this>
     */
    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    /**
     * @return HasOne<AuthorProfile, $this>
     */
    public function authorProfile(): HasOne
    {
        return $this->hasOne(AuthorProfile::class);
    }

    /**
     * @return HasMany<Article, $this>
     */
    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }

    /**
     * @return HasMany<News, $this>
     */
    public function news(): HasMany
    {
        return $this->hasMany(News::class);
    }

    /**
     * @return HasMany<Notice, $this>
     */
    public function notices(): HasMany
    {
        return $this->hasMany(Notice::class);
    }

    /**
     * @return HasMany<Passkey, $this>
     */
    public function passkeys(): HasMany
    {
        return $this->hasMany(Passkey::class);
    }

    /**
     * @return HasMany<DevicePushToken, $this>
     */
    public function devicePushTokens(): HasMany
    {
        return $this->hasMany(DevicePushToken::class);
    }

    /**
     * @return HasOne<UserNotificationPreference, $this>
     */
    public function notificationPreference(): HasOne
    {
        return $this->hasOne(UserNotificationPreference::class);
    }

    public function allowsPushFor(EventAnnouncement $event): bool
    {
        $preference = $this->relationLoaded('notificationPreference')
            ? $this->getRelation('notificationPreference')
            : $this->notificationPreference()->first();

        if (! $preference instanceof UserNotificationPreference) {
            return true;
        }

        return $preference->allowsEvent($event);
    }

    /**
     * @return HasMany<FiscalCouncilMember, $this>
     */
    public function fiscalCouncilMembers(): HasMany
    {
        return $this->hasMany(FiscalCouncilMember::class);
    }

    /**
     * @return HasOne<FiscalCouncilMember, $this>
     */
    public function fiscalCouncilMember(): HasOne
    {
        return $this->hasOne(FiscalCouncilMember::class)->where('active', true);
    }

    /**
     * @return HasOne<Minister, $this>
     */
    public function minister(): HasOne
    {
        return $this->hasOne(Minister::class);
    }

    /**
     * Igreja cujos conteúdos locais este usuário gerencia.
     * No ministro vale a ficha; users.church_id só cobre a conta sem ficha.
     */
    public function contentChurchId(): ?int
    {
        if ($this->role->isChurchRepresentative()) {
            return $this->church_id;
        }

        if (! $this->role->isMinister()) {
            return null;
        }

        if ($this->relationLoaded('minister') || $this->exists) {
            return $this->minister?->church_id ?? $this->church_id;
        }

        return $this->church_id;
    }

    public function contentChurch(): ?Church
    {
        $id = $this->contentChurchId();

        return $id ? Church::find($id) : null;
    }

    public function hasAdminPanelAccess(): bool
    {
        return $this->is_active && $this->role->hasAdminPanelAccess();
    }

    public function canViewSetebanInscricoes(): bool
    {
        return $this->is_active
            && ($this->role->canViewSetebanInscricoes() || (bool) $this->can_access_seteban_inscricoes);
    }

    public function canManageSetebanSite(): bool
    {
        return $this->is_active
            && ($this->role->canManageSetebanSite() || (bool) $this->can_access_seteban_site);
    }

    public function canSetebanSiteAction(string $resource, string $action): bool
    {
        return $this->canManageSetebanSite()
            && SetebanSitePermissions::isValid($resource, $action);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->is_active) {
            return false;
        }

        return match ($panel->getId()) {
            'admin' => $this->hasAdminPanelAccess() || $this->canViewSetebanInscricoes() || $this->canManageSetebanSite(),
            'portal' => $this->role->hasPortalPanelAccess(),
            'ormiban' => $this->role->hasOrmibanPanelAccess(),
            'juban' => $this->role->hasJubanPanelAccess(),
            'conselho-fiscal' => $this->role->hasFiscalCouncilPanelAccess(),
            default => false,
        };
    }

    public function getDefaultPanelUrl(): string
    {
        if ($this->role->isSetebanSiteEditor()) {
            return url('/admin/seteban/site/midias');
        }

        if ($this->role->isSetebanSecretary()) {
            return url('/admin/seteban/inscricoes');
        }

        $panelId = match (true) {
            $this->role->hasAdminPanelAccess() => 'admin',
            $this->role->isMinister() => 'ormiban',
            $this->role->isJubanTreasurer() || $this->role->isJubanPresident() => 'juban',
            $this->role->isFiscalCouncil() => 'conselho-fiscal',
            default => 'portal',
        };

        return url(filament()->getPanel($panelId)->getPath());
    }

    /**
     * Painel em que o link de redefinição abre. Prefere o painel atual quando a
     * pessoa pode entrar nele; senão, o painel padrão do papel.
     */
    public function panelForPasswordReset(): ?Panel
    {
        if (! $this->is_active) {
            return null;
        }

        $current = Filament::getCurrentPanel();

        if ($current instanceof Panel && $this->canAccessPanel($current)) {
            return $current;
        }

        $panelId = match (true) {
            $this->role->hasAdminPanelAccess() || $this->role->isSetebanSecretary() || $this->role->isSetebanSiteEditor() => 'admin',
            $this->role->isMinister() => 'ormiban',
            $this->role->isJubanTreasurer() || $this->role->isJubanPresident() => 'juban',
            $this->role->isFiscalCouncil() => 'conselho-fiscal',
            $this->role->hasPortalPanelAccess() => 'portal',
            default => null,
        };

        if ($panelId === null) {
            return null;
        }

        return Filament::getPanel($panelId);
    }

    public function getFilamentAvatarUrl(): ?string
    {
        $name = urlencode($this->name);

        return "https://ui-avatars.com/api/?name={$name}&color=FFFFFF&background=201820&bold=true";
    }

    /**
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        if (! $this->is_active) {
            return;
        }

        $this->notify(new ResetPassword($token));
    }
}
