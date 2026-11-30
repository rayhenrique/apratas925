<?php

namespace App\Services\Admin;

use App\Enums\UserRole;
use App\Exceptions\Admin\AdminDomainException;
use App\Models\Order;
use App\Models\User;
use App\Support\AdminPasswordPolicy;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;
use SensitiveParameter;

class AdminUserService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, User>
     */
    public function paginateUsers(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $search = is_string($filters['q'] ?? null) ? trim($filters['q']) : '';
        $role = is_string($filters['role'] ?? null) ? trim($filters['role']) : '';
        $sort = is_string($filters['ordenar'] ?? null) ? trim($filters['ordenar']) : 'recent';

        $query = User::query()
            ->withCount('orders');

        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $like = '%'.$escaped.'%';

            $query->where(static function ($sub) use ($like): void {
                $sub->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like);
            });
        }

        if ($role !== '' && UserRole::tryFrom($role) !== null) {
            $query->where('role', $role);
        }

        match ($sort) {
            'name_asc' => $query->orderBy('name')->orderBy('id'),
            'orders_desc' => $query->orderByDesc('orders_count')->orderByDesc('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * @return array{total: int, admins: int, customers: int}
     */
    public function summaryCounts(): array
    {
        $rows = User::query()
            ->selectRaw('role, COUNT(*) as total')
            ->groupBy('role')
            ->pluck('total', 'role');

        $admins = (int) ($rows[UserRole::Admin->value] ?? 0);
        $customers = (int) ($rows[UserRole::Customer->value] ?? 0);

        return [
            'total' => $admins + $customers,
            'admins' => $admins,
            'customers' => $customers,
        ];
    }

    /**
     * Cria um usuário sem fabricar `email_verified_at` nem aceites de documentos legais.
     * `role` permanece fora de `$fillable` e é atribuído explicitamente após validação.
     *
     * @param  array<string, mixed>  $data
     */
    public function createUser(array $data): User
    {
        $role = UserRole::from((string) $data['role']);
        $password = (string) $data['password'];

        if ($role === UserRole::Admin) {
            $this->assertAdminPassword($password);
        }

        return DB::transaction(static function () use ($data, $role, $password): User {
            $user = new User([
                'name' => (string) $data['name'],
                'email' => mb_strtolower(trim((string) $data['email']), 'UTF-8'),
                'phone' => is_string($data['phone'] ?? null) && trim($data['phone']) !== '' ? trim($data['phone']) : null,
                'password' => Hash::make($password),
            ]);

            $user->role = $role;
            $user->save();

            return $user;
        }, attempts: 3);
    }

    /**
     * Atualiza dados, perfil e senha opcional sob transação com lock determinístico em administradores.
     *
     * @param  array<string, mixed>  $data
     * @return array{user: User, sensitive_changed: bool, password_changed: bool, acting_on_self: bool}
     */
    public function updateUser(
        User $actor,
        User $target,
        array $data,
        ?string $currentSessionId = null,
    ): array {
        $newRole = UserRole::from((string) $data['role']);
        $newEmail = mb_strtolower(trim((string) $data['email']), 'UTF-8');
        $newName = (string) $data['name'];
        $newPhone = is_string($data['phone'] ?? null) && trim($data['phone']) !== '' ? trim($data['phone']) : null;
        $rawPassword = is_string($data['password'] ?? null) && $data['password'] !== '' ? $data['password'] : null;

        return DB::transaction(function () use (
            $actor,
            $target,
            $newRole,
            $newEmail,
            $newName,
            $newPhone,
            $rawPassword,
            $currentSessionId,
        ): array {
            // Lock determinístico de todos os administradores em ordem crescente de ID para impedir
            // autorrebaixamento ou remoção do último admin sob concorrência sem risco de deadlock.
            $lockedAdminIds = User::query()
                ->useWritePdo()
                ->where('role', UserRole::Admin->value)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id');

            /** @var User $lockedTarget */
            $lockedTarget = User::query()
                ->useWritePdo()
                ->whereKey($target->id)
                ->lockForUpdate()
                ->firstOrFail();

            $actingOnSelf = $actor->id === $lockedTarget->id;
            $oldRole = $lockedTarget->role;
            $oldEmail = $lockedTarget->email;
            $roleChanged = $oldRole !== $newRole;
            $emailChanged = $oldEmail !== $newEmail;
            $passwordChanged = $rawPassword !== null;

            if ($actingOnSelf && $oldRole === UserRole::Admin && $newRole !== UserRole::Admin) {
                throw new AdminDomainException('Você não pode rebaixar o próprio perfil de administrador.');
            }

            if ($oldRole === UserRole::Admin && $newRole !== UserRole::Admin && $lockedAdminIds->count() <= 1) {
                throw new AdminDomainException('Não é possível rebaixar o último administrador ativo do sistema.');
            }

            if ($oldRole === UserRole::Customer && $newRole === UserRole::Admin) {
                if ($rawPassword === null) {
                    throw new AdminDomainException('Defina uma nova senha forte administrativa ao promover um cliente para administrador.');
                }
                $this->assertAdminPassword($rawPassword);
            } elseif ($passwordChanged && $newRole === UserRole::Admin) {
                $this->assertAdminPassword($rawPassword);
            }

            $lockedTarget->fill([
                'name' => $newName,
                'email' => $newEmail,
                'phone' => $newPhone,
            ]);

            if ($passwordChanged) {
                $lockedTarget->password = Hash::make($rawPassword);
            }

            if ($roleChanged) {
                $lockedTarget->role = $newRole;
            }

            $sensitiveChanged = $roleChanged || $passwordChanged || $emailChanged;

            if ($sensitiveChanged) {
                $lockedTarget->remember_token = Str::random(60);
            }

            $lockedTarget->save();

            if ($sensitiveChanged) {
                $this->revokePasswordResetTokens(array_values(array_unique([$oldEmail, $newEmail])));
                $this->revokeUserSessions(
                    userId: $lockedTarget->id,
                    exceptSessionId: $actingOnSelf ? $currentSessionId : null,
                );
            }

            return [
                'user' => $lockedTarget->fresh(),
                'sensitive_changed' => $sensitiveChanged,
                'password_changed' => $passwordChanged,
                'acting_on_self' => $actingOnSelf,
            ];
        }, attempts: 3);
    }

    /**
     * Exclui definitivamente um usuário sem pedidos vinculados, bloqueando autoexclusão
     * e remoção do último administrador sob concorrência.
     */
    public function deleteUser(User $actor, User $target): void
    {
        try {
            DB::transaction(function () use ($actor, $target): void {
                $lockedAdminIds = User::query()
                    ->useWritePdo()
                    ->where('role', UserRole::Admin->value)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->pluck('id');

                /** @var User $lockedTarget */
                $lockedTarget = User::query()
                    ->useWritePdo()
                    ->whereKey($target->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($actor->id === $lockedTarget->id) {
                    throw new AdminDomainException('Você não pode excluir a própria conta administrativa.');
                }

                if ($lockedTarget->isAdmin() && $lockedAdminIds->count() <= 1) {
                    throw new AdminDomainException('Não é possível excluir o último administrador ativo do sistema.');
                }

                $hasLinkedOrders = Order::query()
                    ->useWritePdo()
                    ->where('user_id', $lockedTarget->id)
                    ->lockForUpdate()
                    ->exists();

                if ($hasLinkedOrders) {
                    throw new AdminDomainException('Não é possível excluir este usuário porque existem pedidos vinculados ao histórico da loja.');
                }

                $this->revokePasswordResetTokens([$lockedTarget->email]);
                $this->revokeUserSessions($lockedTarget->id);

                $lockedTarget->delete();
            }, attempts: 3);
        } catch (QueryException) {
            throw new AdminDomainException('Não é possível excluir este usuário pois há registros vinculados que devem ser preservados.');
        }
    }

    /**
     * @param  list<string>  $emails
     */
    private function revokePasswordResetTokens(array $emails): void
    {
        $filtered = array_values(array_filter($emails, static fn (string $e): bool => $e !== ''));
        if ($filtered === []) {
            return;
        }

        $table = (string) config('auth.passwords.users.table', 'password_reset_tokens');
        DB::table($table)->whereIn('email', $filtered)->delete();
    }

    private function revokeUserSessions(int $userId, ?string $exceptSessionId = null): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        $query = DB::table((string) config('session.table', 'sessions'))
            ->where('user_id', $userId);

        if ($exceptSessionId !== null && $exceptSessionId !== '') {
            $query->where('id', '!=', $exceptSessionId);
        }

        $query->delete();
    }

    private function assertAdminPassword(#[SensitiveParameter] string $password): void
    {
        try {
            AdminPasswordPolicy::assertStrong($password);
        } catch (RuntimeException $exception) {
            throw new AdminDomainException($exception->getMessage(), 0, $exception);
        }
    }
}
