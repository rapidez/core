<checkout-login
    v-slot="checkoutLogin"
    v-bind:allow-passwordless="Boolean({{ (int)(config('rapidez.frontend.allow_guest_on_existing_account')) }})"
    v-bind:allow-guest="Boolean({{ (int)(Rapidez::config('checkout/options/guest_checkout')) }})"
>
    <fieldset partial-submit="first" v-on:partial-submit="(e) => checkoutLogin.go().then(e.detail.resolve).catch(e.detail.reject)" class="flex flex-col gap-3" v-cloak>
        <label>
            <x-rapidez::label>@lang('Email')</x-rapidez::label>
            <x-rapidez::input
                name="email"
                autocomplete="email"
                type="email"
                v-model="checkoutLogin.email"
                v-bind:disabled="window.app.config.globalProperties.loggedIn.value"
                v-on:change="() => checkoutLogin.go()"
                required
            />
        </label>
        <template v-if="!window.app.config.globalProperties.loggedIn.value && (!checkoutLogin.isEmailAvailable || checkoutLogin.createAccount)">
            <label>
                <x-rapidez::label>@lang('Password')</x-rapidez::label>
                <x-rapidez::input.password
                    name="password"
                    v-bind:autocomplete="checkoutLogin.createAccount ? 'new-password' : 'current-password'"
                    v-model="checkoutLogin.password"
                    v-bind:required="checkoutLogin.createAccount || !checkoutLogin.allowPasswordless ? 'required' : null"
                />
            </label>
        </template>
        @if (App::providerIsLoaded('Rapidez\Account\AccountServiceProvider'))
            <a href="{{ route('account.forgotpassword') }}" class="inline-block text-sm hover:underline mt-5" v-if="!checkoutLogin.isEmailAvailable">
                @lang('Forgot your password?')
            </a>
        @endif
        <template v-if="!window.app.config.globalProperties.loggedIn.value && checkoutLogin.createAccount">
            <label>
                <x-rapidez::label>@lang('Repeat password')</x-rapidez::label>
                <x-rapidez::input.password
                    name="password_repeat"
                    autocomplete="new-password"
                    v-model="checkoutLogin.password_repeat"
                    required
            />
            </label>
            <label>
                <x-rapidez::label>@lang('First name')</x-rapidez::label>
                <x-rapidez::input
                    name="firstname"
                    autocomplete="given-name"
                    type="text"
                    v-model="checkoutLogin.firstname"
                    required
                />
            </label>
            <label>
                <x-rapidez::label>@lang('Last name')</x-rapidez::label>
                <x-rapidez::input
                    name="lastname"
                    autocomplete="family-name"
                    type="text"
                    v-model="checkoutLogin.lastname"
                    required
                />
            </label>
        </template>
        <template v-if="!window.app.config.globalProperties.loggedIn.value && checkoutLogin.isEmailAvailable">
            <x-rapidez::input.checkbox v-model="checkoutLogin.createAccount" data-testid="create-account">
                @lang('Create an account')
            </x-rapidez::input.checkbox>
        </template>
        @if ($onestep ?? false)
            <template v-if="!loggedIn && (checkoutLogin.createAccount || !checkoutLogin.isEmailAvailable)">
                <x-rapidez::button.conversion v-on:click="checkoutLogin.go" type="button" formnovalidate data-testid="login" class="mt-3" loader>
                    <template v-if="checkoutLogin.createAccount && checkoutLogin.isEmailAvailable">@lang('Register')</template>
                    <template v-else>@lang('Login')</template>
                </x-rapidez::button.conversion>
            </template>
        @endif
    </fieldset>
</checkout-login>
