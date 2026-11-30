<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Exceptions\Admin\AdminDomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DestroyAdminUserRequest;
use App\Http\Requests\Admin\StoreAdminUserRequest;
use App\Http\Requests\Admin\UpdateAdminUserRequest;
use App\Http\Requests\Admin\UserIndexRequest;
use App\Models\User;
use App\Services\Admin\AdminUserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AdminUserController extends Controller
{
    public function __construct(
        private readonly AdminUserService $userService,
    ) {}

    public function index(UserIndexRequest $request): View
    {
        $this->authorize('viewAny', User::class);

        $filters = $request->validated();

        return view('admin.users.index', [
            'users' => $this->userService->paginateUsers($filters),
            'summary' => $this->userService->summaryCounts(),
            'filters' => $filters,
            'roles' => UserRole::cases(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', User::class);

        return view('admin.users.create', [
            'roles' => UserRole::cases(),
        ]);
    }

    public function store(StoreAdminUserRequest $request): RedirectResponse
    {
        $this->authorize('create', User::class);

        try {
            $user = $this->userService->createUser($request->validated());
        } catch (AdminDomainException $exception) {
            return redirect()
                ->back()
                ->withInput($request->except(['password', 'password_confirmation', 'current_password']))
                ->withErrors(['user' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.users.show', $user)
            ->with('status', 'Usuário cadastrado com sucesso.');
    }

    public function show(User $user): View
    {
        $this->authorize('view', $user);

        $user->loadCount('orders');
        $recentOrders = $user->orders()
            ->latest('created_at')
            ->limit(10)
            ->get();

        $adminCount = User::query()
            ->where('role', UserRole::Admin->value)
            ->count();

        return view('admin.users.show', [
            'managedUser' => $user,
            'recentOrders' => $recentOrders,
            'adminCount' => $adminCount,
        ]);
    }

    public function edit(User $user): View
    {
        $this->authorize('update', $user);

        $user->loadCount('orders');
        $adminCount = User::query()
            ->where('role', UserRole::Admin->value)
            ->count();

        return view('admin.users.edit', [
            'managedUser' => $user,
            'roles' => UserRole::cases(),
            'adminCount' => $adminCount,
        ]);
    }

    public function update(UpdateAdminUserRequest $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $result = $this->userService->updateUser(
                actor: $actor,
                target: $user,
                data: $request->validated(),
                currentSessionId: $request->session()->getId(),
            );
        } catch (AdminDomainException $exception) {
            return redirect()
                ->back()
                ->withInput($request->except(['password', 'password_confirmation', 'current_password']))
                ->withErrors(['user' => $exception->getMessage()]);
        }

        if ($result['acting_on_self'] && $result['sensitive_changed']) {
            $request->session()->regenerate();
            Auth::guard('web')->login($result['user']);
            if ($result['password_changed']) {
                $request->session()->put('password_hash_web', $result['user']->getAuthPassword());
            }
        }

        $statusMessage = $result['sensitive_changed']
            ? ($result['acting_on_self']
                ? 'Dados atualizados com sucesso. Outras sessões da sua conta foram encerradas.'
                : 'Usuário atualizado com sucesso. Sessões e links de recuperação anteriores foram revogados.')
            : 'Usuário atualizado com sucesso.';

        return redirect()
            ->route('admin.users.show', $result['user'])
            ->with('status', $statusMessage);
    }

    public function destroy(DestroyAdminUserRequest $request, User $user): RedirectResponse
    {
        $this->authorize('delete', $user);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->userService->deleteUser($actor, $user);
        } catch (AdminDomainException $exception) {
            return redirect()
                ->back()
                ->withErrors(['user' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.users.index')
            ->with('status', 'Usuário excluído com sucesso.');
    }
}
