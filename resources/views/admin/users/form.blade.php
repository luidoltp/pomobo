<form action="{{ $action }}" method="post">
    @csrf
    @if ($method !== 'POST') @method($method) @endif
    <div class="field"><label for="username">{{ __('ui.auth.username') }}</label><input id="username" name="username" type="text" value="{{ old('username', $managedUser?->username) }}" maxlength="80" pattern="[A-Za-z0-9_-]+" required autocomplete="off"></div>
    <div class="field"><label for="display_name">{{ __('ui.auth.display_name') }}</label><input id="display_name" name="display_name" type="text" value="{{ old('display_name', $managedUser?->display_name) }}" maxlength="120" required autocomplete="off"></div>
    <div class="field"><label for="email">{{ __('ui.auth.email') }} <span class="optional">({{ __('ui.common.optional') }})</span></label><input id="email" name="email" type="email" value="{{ old('email', $managedUser?->email) }}" maxlength="255" autocomplete="off"></div>
    <div class="field"><label for="password">{{ $managedUser === null ? __('ui.auth.password') : __('ui.auth.new_password_optional') }}</label><input id="password" name="password" type="password" @if ($managedUser === null) required @endif minlength="8" autocomplete="new-password"></div>
    <div class="field"><label for="password_confirmation">{{ __('ui.auth.password_confirmation') }}</label><input id="password_confirmation" name="password_confirmation" type="password" @if ($managedUser === null) required @endif minlength="8" autocomplete="new-password"></div>
    <input type="hidden" name="is_active" value="0">
    <label class="check-row"><input name="is_active" type="checkbox" value="1" @checked(old('is_active', $managedUser?->is_active ?? true))><span>{{ __('ui.common.active') }}</span></label>
    <input type="hidden" name="is_admin" value="0">
    <label class="check-row"><input name="is_admin" type="checkbox" value="1" @checked(old('is_admin', $managedUser?->is_admin ?? false))><span>{{ __('ui.common.administrator') }}</span></label>
    <div class="form-actions"><button class="button button-primary" type="submit">{{ $submitLabel }}</button><a class="button button-secondary" href="{{ route('admin.users.index') }}">{{ __('ui.common.cancel') }}</a></div>
</form>
