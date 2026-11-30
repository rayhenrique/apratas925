@php
    $isEdit = isset($managedUser);
    $isSelf = $isEdit && auth()->id() === $managedUser->id;
    $currentRoleValue = old('role', $isEdit ? $managedUser->role->value : 'customer');
    $isLastAdmin = $isEdit && $managedUser->isAdmin() && (($adminCount ?? 0) <= 1);
    $lockAdminRole = $isEdit && $managedUser->isAdmin() && ($isSelf || $isLastAdmin);
@endphp

<div
    x-data="{
        role: @js($currentRoleValue),
        originalRole: @js($isEdit ? $managedUser->role->value : ''),
        isEdit: @js($isEdit),
        password: '',
        get isAdminTarget() { return this.role === 'admin'; },
        get isPromotingToAdmin() { return this.isEdit && this.originalRole === 'customer' && this.role === 'admin'; },
        get requiresCurrentPassword() {
            if (!this.isEdit) {
                return this.role === 'admin';
            }
            return this.role !== this.originalRole || this.password.length > 0 || this.originalRole === 'admin';
        }
    }"
    class="space-y-6"
>
    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <label for="user-name" class="mb-1.5 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">
                Nome completo <span class="text-status-soldout">*</span>
            </label>
            <input
                id="user-name"
                type="text"
                name="name"
                value="{{ old('name', $isEdit ? $managedUser->name : '') }}"
                required
                minlength="2"
                maxlength="120"
                autocomplete="name"
                class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-alabaster px-3.5 text-base sm:text-sm text-ink focus:border-ink focus:bg-surface focus:outline-none"
            >
            @error('name')
                <p class="mt-1 text-xs text-status-soldout">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="user-email" class="mb-1.5 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">
                E-mail <span class="text-status-soldout">*</span>
            </label>
            <input
                id="user-email"
                type="email"
                name="email"
                value="{{ old('email', $isEdit ? $managedUser->email : '') }}"
                required
                maxlength="150"
                autocomplete="email"
                class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-alabaster px-3.5 text-base sm:text-sm text-ink focus:border-ink focus:bg-surface focus:outline-none"
            >
            @error('email')
                <p class="mt-1 text-xs text-status-soldout">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="user-phone" class="mb-1.5 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">
                Telefone / WhatsApp <span class="font-normal lowercase text-graphite/70">(opcional)</span>
            </label>
            <input
                id="user-phone"
                type="tel"
                name="phone"
                value="{{ old('phone', $isEdit ? $managedUser->phone : '') }}"
                maxlength="20"
                inputmode="tel"
                autocomplete="tel"
                placeholder="(11) 99999-9999"
                class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-alabaster px-3.5 text-base sm:text-sm text-ink focus:border-ink focus:bg-surface focus:outline-none"
            >
            @error('phone')
                <p class="mt-1 text-xs text-status-soldout">{{ $message }}</p>
            @enderror
        </div>

        <div class="sm:col-span-2">
            <label for="user-role" class="mb-1.5 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">
                Perfil de acesso <span class="text-status-soldout">*</span>
            </label>
            @if ($lockAdminRole)
                <input type="hidden" name="role" value="admin">
                <select
                    id="user-role"
                    disabled
                    class="min-h-[44px] w-full cursor-not-allowed rounded-[4px] border border-hairline bg-linen px-3.5 text-base sm:text-sm text-graphite"
                >
                    <option value="admin" selected>Administrador</option>
                </select>
                <p class="mt-1.5 text-xs text-graphite">
                    @if ($isSelf)
                        Por segurança, não é permitido rebaixar o próprio perfil de administrador.
                    @else
                        Esta é a única conta administrativa ativa e não pode ser rebaixada.
                    @endif
                </p>
            @else
                <select
                    id="user-role"
                    name="role"
                    x-model="role"
                    required
                    class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3.5 text-base sm:text-sm text-ink focus:border-ink focus:outline-none"
                >
                    @foreach ($roles as $roleOption)
                        <option value="{{ $roleOption->value }}" @selected($currentRoleValue === $roleOption->value)>
                            {{ $roleOption->label() }}
                        </option>
                    @endforeach
                </select>
                <p class="mt-1.5 text-xs text-graphite">
                    Clientes acessam apenas a vitrine e Meus Pedidos. Administradores têm acesso integral ao painel de gestão.
                </p>
            @endif
            @error('role')
                <p class="mt-1 text-xs text-status-soldout">{{ $message }}</p>
            @enderror
        </div>
    </div>

    <div class="rounded-[4px] border border-hairline bg-linen/60 p-4 sm:p-5 space-y-4">
        <div>
            <p class="text-[11px] font-medium uppercase tracking-[0.16em] text-ink">
                {{ $isEdit ? 'Redefinição de Senha' : 'Senha de Acesso' }}
            </p>
            <p class="mt-1 text-xs leading-relaxed text-graphite">
                @if ($isEdit)
                    Deixe em branco para manter a senha atual. Ao promover um cliente para administrador, é obrigatório definir uma nova senha forte (mínimo de 12 caracteres com letras e números).
                @else
                    Contas de cliente exigem ao menos 8 caracteres (letras e números). Contas administrativas exigem ao menos 12 caracteres (letras e números) e não aceitam senhas previsíveis.
                @endif
            </p>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label for="user-password" class="mb-1.5 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">
                    {{ $isEdit ? 'Nova senha' : 'Senha' }}
                    <span x-show="!isEdit || isPromotingToAdmin" class="text-status-soldout">*</span>
                </label>
                <input
                    id="user-password"
                    type="password"
                    name="password"
                    x-model="password"
                    :required="!isEdit || isPromotingToAdmin"
                    autocomplete="new-password"
                    class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3.5 text-base sm:text-sm text-ink focus:border-ink focus:outline-none"
                >
                @error('password')
                    <p class="mt-1 text-xs text-status-soldout">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="user-password-confirmation" class="mb-1.5 block text-[11px] font-medium uppercase tracking-[0.14em] text-graphite">
                    Confirmar senha
                    <span x-show="!isEdit || isPromotingToAdmin || password.length > 0" class="text-status-soldout">*</span>
                </label>
                <input
                    id="user-password-confirmation"
                    type="password"
                    name="password_confirmation"
                    :required="!isEdit || isPromotingToAdmin || password.length > 0"
                    autocomplete="new-password"
                    class="min-h-[44px] w-full rounded-[4px] border border-hairline bg-surface px-3.5 text-base sm:text-sm text-ink focus:border-ink focus:outline-none"
                >
            </div>
        </div>
    </div>

    <div class="rounded-[4px] border border-hairline bg-surface p-4 sm:p-5 space-y-3">
        <div>
            <label for="admin-current-password" class="block text-[11px] font-medium uppercase tracking-[0.16em] text-ink">
                Confirmação de Segurança — Sua senha atual de administrador
                <span x-show="requiresCurrentPassword" class="text-status-soldout">*</span>
            </label>
            <p class="mt-1 text-xs leading-relaxed text-graphite">
                @if ($isEdit)
                    Obrigatória ao alterar perfil, definir nova senha ou modificar o e-mail de uma conta administrativa. Alterações sensíveis revogam sessões e links de recuperação anteriores.
                @else
                    Obrigatória ao cadastrar uma nova conta com perfil Administrador.
                @endif
            </p>
        </div>

        <input
            id="admin-current-password"
            type="password"
            name="current_password"
            autocomplete="current-password"
            placeholder="Digite sua senha atual para confirmar"
            class="min-h-[44px] w-full max-w-md rounded-[4px] border border-hairline bg-alabaster px-3.5 text-base sm:text-sm text-ink focus:border-ink focus:bg-surface focus:outline-none"
        >
        @error('current_password')
            <p class="text-xs text-status-soldout">{{ $message }}</p>
        @enderror
    </div>
</div>
