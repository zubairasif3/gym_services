@extends('web.layouts.app')
@section('title', __('web.register.title'))

@push('styles')
<style>
    .register-page {
        min-height: 100vh;
        background-color: #2d2d2d;
        padding: 40px 20px;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .register-container {
        width: 100%;
        max-width: 1200px;
        margin: 0 auto;
    }

    .register-logo {
        text-align: center;
        margin-bottom: 40px;
    }

    .register-logo .header-logo {
        display: inline-block;
        text-decoration: none;
    }

    .register-logo .header-logo img {
        max-width: 120px;
        height: auto;
    }

    .register-tabs {
        display: flex;
        justify-content: center;
        gap: 0;
        margin-bottom: 30px;
        border-bottom: 2px solid rgba(0, 179, 241, 0.3);
        padding-bottom: 0;
    }

    .register-tab {
        padding: 5px 40px;
        background: transparent;
        border: 1px solid #00b3f1;
        border-bottom: 0px;
        border-radius: 12px 12px 0px 0px;
        color: white;
        font-size: 16px;
        font-weight: 500;
        cursor: pointer;
        position: relative;
        transition: all 0.3s ease;
        font-family: var(--body-font-family);
    }

    .register-tab.active {
        color: #00b3f1;
    }

    /* .register-tab.active::after {
        content: '';
        position: absolute;
        bottom: -2px;
        left: 0;
        right: 0;
        height: 3px;
        background-color: #00b3f1;
    } */

    .register-form-container {
        background: transparent;
        padding: 0;
    }

    .register-form-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 20px;
        margin-bottom: 25px;
    }

    .form-group-register {
        position: relative;
    }

    .form-label-register {
        display: block;
        color: white;
        font-size: 14px;
        font-weight: 400;
        margin-bottom: 8px;
        font-family: var(--body-font-family, 'DM Sans', sans-serif);
        padding-left: 10px;
    }

    .form-label-register .required {
        color: #00b3f1;
        margin-left: 3px;
    }

    .form-input-register {
        width: 100%;
        padding: 12px 15px;
        background: transparent;
        border: 1px solid #00b3f1;
        border-radius: 12px;
        color: white;
        font-size: 14px;
        font-family: var(--body-font-family);
        transition: border-color 0.3s 
    ease;
    }

    .form-input-register:focus {
        outline: none;
        border-color: #00b3f1;
        box-shadow: 0 0 0 2px rgba(0, 179, 241, 0.1);
    }

    .form-input-register::placeholder {
        color: #999;
    }

    .form-select-register {
        width: 100%;
        padding: 12px 35px 12px 15px;
        background: transparent;
        border: 1px solid #00b3f1;
        border-radius: 12px;
        color: white;
        font-size: 14px;
        font-family: var(--body-font-family);
        appearance: none;
        background-image: url(data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%2300b3f1' d='M6 9L1 4h10z'/%3E%3C/svg%3E);
        background-repeat: no-repeat;
        background-position: right 15px center;
        cursor: pointer;
    }

    .form-select-register:focus {
        outline: none;
        border-color: #00b3f1;
        box-shadow: 0 0 0 2px rgba(0, 179, 241, 0.1);
        background: white;
        color: #222;
    }

    .form-select-register option {
        color: #222;
        background: #fff;
    }

    .password-wrapper {
        position: relative;
    }

    .password-toggle {
        position: absolute;
        right: 15px;
        top: 50%;
        transform: translateY(-50%);
        background: none;
        border: none;
        color: #00b3f1;
        cursor: pointer;
        padding: 5px;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .password-toggle:hover {
        opacity: 0.8;
    }

    .password-toggle i {
        font-size: 18px;
    }

    .required-fields-note {
        color: #00b3f1;
        font-size: 13px;
        margin-top: 15px;
        margin-bottom: 20px;
    }

    .privacy-checkbox-wrapper {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        margin-bottom: 30px;
    }

    .privacy-checkbox {
        width: 18px;
        height: 18px;
        min-width: 18px;
        margin-top: 2px;
        cursor: pointer;
        accent-color: #00b3f1;
    }

    .privacy-text {
        color: white;
        font-size: 13px;
        line-height: 1.6;
        font-family: var(--body-font-family, 'DM Sans', sans-serif);
    }

    .privacy-text a {
        color: #00b3f1;
        text-decoration: none;
    }

    .privacy-text a:hover {
        text-decoration: underline;
    }

    .error-message {
        color: #ff4444;
        font-size: 12px;
        margin-top: 5px;
        padding-left: 10px;
        font-family: var(--body-font-family, 'DM Sans', sans-serif);
    }

    .form-input-register.error,
    .form-select-register.error {
        border-color: #ff4444;
    }

    .alert-error {
        background-color: rgba(255, 68, 68, 0.1);
        border: 1px solid #ff4444;
        color: #ffcccc;
        padding: 12px 15px;
        border-radius: 8px;
        margin-bottom: 20px;
        font-size: 14px;
        font-family: var(--body-font-family, 'DM Sans', sans-serif);
    }

    .alert-error ul {
        margin: 5px 0 0 20px;
        padding: 0;
    }

    .register-submit-btn {
        width: 100%;
        max-width: 400px;
        margin: 0 auto;
        padding: 15px 30px;
        background: #00b3f1;
        border: 1px solid white;
        border-radius: 4px;
        color: white;
        font-size: 16px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s ease;
        font-family: var(--body-font-family, 'DM Sans', sans-serif);
        display: block;
    }

    .register-submit-btn:hover {
        background: #0099cc;
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0, 179, 241, 0.3);
    }

    .register-submit-btn:active {
        transform: translateY(0);
    }

    .tab-content {
        display: none;
    }

    .tab-content.active {
        display: block;
    }

    @media (max-width: 992px) {
        .register-form-grid {
            grid-template-columns: repeat(2, 1fr);
        }
    }

    @media (max-width: 576px) {
        .register-form-grid {
            grid-template-columns: 1fr;
        }

        .register-tab {
            padding: 12px 20px;
            font-size: 14px;
        }

        .register-logo-text {
            font-size: 24px;
        }
    }
</style>
@endpush

@section('content')
<style>
    /* Hide header and footer on register page */
    .header-nav,
    .footer-style1 {
        display: none !important;
    }
    
    .body_content {
        padding-top: 0 !important;
    }
    
    .register-page {
        margin-top: 0;
    }
</style>
<div class="register-page">
    <div class="register-container">
        <!-- Logo -->
        <div class="register-logo">
            <a class="header-logo logo1" href="{{ route('web.index') }}">
                <img src="{{ asset('web/images/logo.png') }}" alt="Header Logo" width="120px">
            </a>
        </div>

        <!-- Tabs -->
        <div class="register-tabs">
            <button type="button" class="register-tab active" data-tab="customer">{{ __('web.register.customer') }}</button>
            <button type="button" class="register-tab" data-tab="professional">{{ __('web.register.professionals') }}</button>
        </div>

        <!-- Customer Form -->
        <form action="{{ route('web.register.process') }}" method="post" id="customerForm" class="tab-content active">
            @csrf
            <input type="hidden" name="user_type" value="2">
            <div class="register-form-container">
                @if($errors->any() && old('user_type') == '2')
                    <div class="alert-error">
                        <strong>{{ __('web.register.errors') }}</strong>
                        <ul>
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if(session('error'))
                    <div class="alert-error">
                        {{ session('error') }}
                    </div>
                @endif

                <div class="register-form-grid">
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.name') }}<span class="required">*</span>
                        </label>
                        <input type="text" class="form-input-register @error('name') error @enderror" name="name" placeholder="{{ __('web.register.name') }}" value="{{ old('name') }}" required>
                        @error('name')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.surname') }}<span class="required">*</span>
                        </label>
                        <input type="text" class="form-input-register @error('surname') error @enderror" name="surname" placeholder="{{ __('web.register.surname') }}" value="{{ old('surname') }}" required>
                        @error('surname')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.date_of_birth') }}<span class="required">*</span>
                        </label>
                        <input type="date" class="form-input-register @error('date_of_birth') error @enderror" name="date_of_birth" value="{{ old('date_of_birth') }}" required>
                        @error('date_of_birth')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.username') }}<span class="required">*</span>
                        </label>
                        <input type="text" class="form-input-register @error('username') error @enderror" name="username" placeholder="{{ __('web.register.username') }}" value="{{ old('username') }}" required>
                        @error('username')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.email') }}<span class="required">*</span>
                        </label>
                        <input type="email" class="form-input-register @error('email') error @enderror" name="email" placeholder="email@example.com" value="{{ old('email') }}" required>
                        @error('email')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.country') }}<span class="required">*</span>
                        </label>
                        <input type="text" class="form-input-register @error('country') error @enderror" name="country" placeholder="{{ __('web.register.country') }}" value="{{ old('country') }}" required>
                        @error('country')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.city') }}<span class="required">*</span>
                        </label>
                        <input type="text" class="form-input-register @error('city') error @enderror" name="city" placeholder="{{ __('web.register.city') }}" value="{{ old('city') }}" required>
                        @error('city')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.zip_code') }}<span class="required">*</span>
                        </label>
                        <input type="text" class="form-input-register @error('cap') error @enderror" name="cap" placeholder="{{ __('web.register.zip_code') }}" value="{{ old('cap') }}" required>
                        @error('cap')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group-register">
                        <label class="form-label-register notranslate" translate="no">
                            {{ __('web.register.password') }}<span class="required">*</span>
                        </label>
                        <div class="password-wrapper">
                            <input type="password" class="form-input-register @error('password') error @enderror" name="password" id="customer_password" placeholder="{{ __('web.register.password') }}" required>
                            <button type="button" class="password-toggle" onclick="togglePassword('customer_password', this)">
                                <i class="far fa-eye"></i>
                            </button>
                        </div>
                        @error('password')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.confirm_password') }}<span class="required">*</span>
                        </label>
                        <div class="password-wrapper">
                            <input type="password" class="form-input-register" name="password_confirmation" id="customer_password_confirmation" placeholder="{{ __('web.register.confirm_password') }}" required>
                            <button type="button" class="password-toggle" onclick="togglePassword('customer_password_confirmation', this)">
                                <i class="far fa-eye"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <p class="required-fields-note">{{ __('web.register.required_fields') }}</p>

                <div class="privacy-checkbox-wrapper">
                    <input type="checkbox" class="privacy-checkbox @error('privacy_consent') error @enderror" id="customer_privacy" name="privacy_consent" {{ old('privacy_consent') ? 'checked' : '' }} required>
                    <label for="customer_privacy" class="privacy-text">
                        {!! __('web.register.privacy_text', ['privacy' => '<a href="' . route('web.privacy_policy') . '" target="_blank">' . __('web.register.privacy_policy') . '</a>']) !!}
                    </label>
                </div>
                @error('privacy_consent')
                    <div class="error-message" style="margin-top: -20px; margin-bottom: 15px;">{{ $message }}</div>
                @enderror

                <button type="submit" class="register-submit-btn">{{ __('web.register.create_account') }}</button>
            </div>
        </form>

        <!-- Professional Form -->
        <form action="{{ route('web.register.process') }}" method="post" id="professionalForm" class="tab-content">
            @csrf
            <input type="hidden" name="user_type" value="3">
            <div class="register-form-container">
                @if($errors->any() && old('user_type') == '3')
                    <div class="alert-error">
                        <strong>{{ __('web.register.errors') }}</strong>
                        <ul>
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if(session('error'))
                    <div class="alert-error">
                        {{ session('error') }}
                    </div>
                @endif

                <div class="register-form-grid">
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.name') }}<span class="required">*</span>
                        </label>
                        <input type="text" class="form-input-register @error('name') error @enderror" name="name" placeholder="{{ __('web.register.name') }}" value="{{ old('name') }}" required>
                        @error('name')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.surname') }}<span class="required">*</span>
                        </label>
                        <input type="text" class="form-input-register @error('surname') error @enderror" name="surname" placeholder="{{ __('web.register.surname') }}" value="{{ old('surname') }}" required>
                        @error('surname')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    {{-- <div class="form-group-register">
                        <label class="form-label-register">
                            Business Name<span class="required">*</span>
                        </label>
                        <input type="text" class="form-input-register @error('business_name') error @enderror" name="business_name" placeholder="Business Name" value="{{ old('business_name') }}" required>
                        @error('business_name')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div> --}}
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.username') }}<span class="required">*</span>
                        </label>
                        <input type="text" class="form-input-register @error('username') error @enderror" name="username" placeholder="{{ __('web.register.username') }}" value="{{ old('username') }}" required>
                        @error('username')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.email') }}<span class="required">*</span>
                        </label>
                        <input type="email" class="form-input-register @error('email') error @enderror" name="email" placeholder="email@example.com" value="{{ old('email') }}" required>
                        @error('email')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.country') }}<span class="required">*</span>
                        </label>
                        <input type="text" class="form-input-register @error('country') error @enderror" name="country" placeholder="{{ __('web.register.country') }}" value="{{ old('country') }}" required>
                        @error('country')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.city') }}<span class="required">*</span>
                        </label>
                        <input type="text" class="form-input-register @error('city') error @enderror" name="city" placeholder="{{ __('web.register.city') }}" value="{{ old('city') }}" required>
                        @error('city')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.address') }}
                        </label>
                        <input type="text" class="form-input-register @error('address') error @enderror" name="address" placeholder="{{ __('web.register.address') }}" value="{{ old('address') }}">
                        @error('address')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.zip_code') }}<span class="required">*</span>
                        </label>
                        <input type="text" class="form-input-register @error('cap') error @enderror" name="cap" placeholder="{{ __('web.register.zip_code') }}" value="{{ old('cap') }}" required>
                        @error('cap')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.choose_category') }}<span class="required">*</span>
                        </label>
                        <select class="form-select-register @error('category_id') error @enderror" name="category_id" id="professional_category" required>
                            <option value="">{{ __('web.register.choose_category') }}</option>
                            @foreach($active_categories as $category)
                                <option value="{{ $category->id }}" {{ old('category_id') == $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
                            @endforeach
                        </select>
                        @error('category_id')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.subcategory_1') }}<span class="required">*</span>
                        </label>
                        <select class="form-select-register @error('subcategory_1') error @enderror" name="subcategory_1" id="professional_subcategory_1" required>
                            <option value="">{{ __('web.register.select_category_first') }}</option>
                        </select>
                        @error('subcategory_1')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.subcategory_2') }}
                        </label>
                        <select class="form-select-register @error('subcategory_2') error @enderror" name="subcategory_2" id="professional_subcategory_2">
                            <option value="">{{ __('web.register.optional') }}</option>
                        </select>
                        @error('subcategory_2')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.subcategory_3') }}
                        </label>
                        <select class="form-select-register @error('subcategory_3') error @enderror" name="subcategory_3" id="professional_subcategory_3">
                            <option value="">{{ __('web.register.optional') }}</option>
                        </select>
                        @error('subcategory_3')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group-register">
                        <label class="form-label-register notranslate" translate="no">
                            {{ __('web.register.password') }}<span class="required">*</span>
                        </label>
                        <div class="password-wrapper">
                            <input type="password" class="form-input-register @error('password') error @enderror" name="password" id="professional_password" placeholder="{{ __('web.register.password') }}" required>
                            <button type="button" class="password-toggle" onclick="togglePassword('professional_password', this)">
                                <i class="far fa-eye"></i>
                            </button>
                        </div>
                        @error('password')
                            <div class="error-message">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group-register">
                        <label class="form-label-register">
                            {{ __('web.register.confirm_password') }}<span class="required">*</span>
                        </label>
                        <div class="password-wrapper">
                            <input type="password" class="form-input-register" name="password_confirmation" id="professional_password_confirmation" placeholder="{{ __('web.register.confirm_password') }}" required>
                            <button type="button" class="password-toggle" onclick="togglePassword('professional_password_confirmation', this)">
                                <i class="far fa-eye"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Credit Card Section for Professionals -->
                <div class="credit-card-section" style="margin: 30px 0; padding: 25px; background: rgba(0, 179, 241, 0.05); border: 1px solid #00b3f1; border-radius: 12px;">
                    <h3 style="color: white; font-size: 18px; margin-bottom: 15px; font-family: var(--body-font-family, 'DM Sans', sans-serif);">
                        {{ __('web.register.payment_information') }} <span class="required">*</span>
                    </h3>
                    <p style="color: #00b3f1; font-size: 13px; margin-bottom: 20px; font-family: var(--body-font-family, 'DM Sans', sans-serif);">
                        {{ __('web.register.payment_note') }}
                    </p>
                    <div id="professional-card-element" style="padding: 12px; background: transparent; border: 1px solid #00b3f1; border-radius: 12px; margin-bottom: 10px;">
                        <!-- Stripe Elements will create form elements here -->
                    </div>
                    <p style="color: #00b3f1; font-size: 12px; margin: 4px 2px 0; font-family: var(--body-font-family, 'DM Sans', sans-serif);">
                        {{ __('web.register.trial_note') }}
                    </p>
                    <div id="professional-card-errors" role="alert" style="color: #ff4444; font-size: 13px; margin-top: 10px; min-height: 20px;"></div>
                    <input type="hidden" name="payment_method_id" id="professional_payment_method_id">
                </div>

                <p class="required-fields-note">{{ __('web.register.required_fields') }}</p>

                <div class="privacy-checkbox-wrapper">
                    <input type="checkbox" class="privacy-checkbox @error('privacy_consent') error @enderror" id="professional_privacy" name="privacy_consent" {{ old('privacy_consent') ? 'checked' : '' }} required>
                    <label for="professional_privacy" class="privacy-text">
                        {!! __('web.register.privacy_text', ['privacy' => '<a href="' . route('web.privacy_policy') . '" target="_blank">' . __('web.register.privacy_policy') . '</a>']) !!}
                    </label>
                </div>
                @error('privacy_consent')
                    <div class="error-message" style="margin-top: -20px; margin-bottom: 15px;">{{ $message }}</div>
                @enderror

                <button type="submit" class="register-submit-btn" id="professional-submit-btn">{{ __('web.register.create_account') }}</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://js.stripe.com/v3/"></script>
<script>
    window.webRegisterTranslations = {
        selectCategoryFirst: @json(__('web.register.select_category_first')),
        optional: @json(__('web.register.optional')),
        selectSubcategory: @json(__('web.register.select_subcategory')),
        createAccount: @json(__('web.register.create_account')),
        processing: @json(__('web.register.processing')),
        paymentFailed: @json(__('web.register.payment_failed')),
        paymentCardRequired: @json(__('web.register.payment_card_required')),
    };

    window.registerSubcategoriesByCategory = @json($registerSubcategoriesByCategory);

    let professionalStripe;
    let professionalCardElement;
    let professionalCardErrors;

    function friendlyPaymentError(error) {
        if (error && (error.type === 'card_error' || error.type === 'validation_error') && error.message) {
            return error.message;
        }
        return window.webRegisterTranslations.paymentFailed;
    }

    function fillSubcategorySelects(list, prefix, restoreValues) {
        ['1', '2', '3'].forEach(function (num) {
            const select = document.getElementById(prefix + '_subcategory_' + num);
            if (!select) {
                return;
            }
            const isRequired = num === '1';
            select.innerHTML = '';
            const placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = isRequired
                ? window.webRegisterTranslations.selectSubcategory
                : window.webRegisterTranslations.optional;
            select.appendChild(placeholder);
            list.forEach(function (subcategory) {
                const option = document.createElement('option');
                option.value = subcategory.id;
                option.textContent = subcategory.name;
                select.appendChild(option);
            });
            if (restoreValues && restoreValues['subcategory_' + num]) {
                select.value = restoreValues['subcategory_' + num];
            }
        });
    }

    function resetSubcategorySelects(prefix) {
        ['1', '2', '3'].forEach(function (num) {
            const select = document.getElementById(prefix + '_subcategory_' + num);
            if (!select) {
                return;
            }
            select.innerHTML = '';
            const option = document.createElement('option');
            option.value = '';
            option.textContent = num === '1'
                ? window.webRegisterTranslations.selectCategoryFirst
                : window.webRegisterTranslations.optional;
            select.appendChild(option);
        });
    }

    function loadSubcategories(categoryId, prefix, restoreValues) {
        restoreValues = restoreValues || null;
        if (!categoryId) {
            resetSubcategorySelects(prefix);
            return;
        }

        const embedded = (window.registerSubcategoriesByCategory || {})[String(categoryId)];
        if (Array.isArray(embedded) && embedded.length) {
            fillSubcategorySelects(embedded, prefix, restoreValues);
            return;
        }

        fetch('/api/subcategories/' + encodeURIComponent(categoryId), {
            headers: { 'Accept': 'application/json' },
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                fillSubcategorySelects(Array.isArray(data) ? data : [], prefix, restoreValues);
            })
            .catch(function () {
                resetSubcategorySelects(prefix);
            });
    }

    function mountProfessionalCard() {
        if (!professionalStripe || professionalCardElement) {
            return;
        }
        const mount = document.getElementById('professional-card-element');
        if (!mount) {
            return;
        }
        const professionalElements = professionalStripe.elements();
        professionalCardElement = professionalElements.create('card', {
            style: {
                base: {
                    color: '#ffffff',
                    fontFamily: "'DM Sans', sans-serif",
                    fontSize: '14px',
                    '::placeholder': { color: '#999999' },
                },
                invalid: { color: '#ff4444' },
            },
        });
        professionalCardElement.mount('#professional-card-element');
        professionalCardErrors = document.getElementById('professional-card-errors');
        professionalCardElement.on('change', function (event) {
            if (!professionalCardErrors) {
                return;
            }
            professionalCardErrors.textContent = event.error ? friendlyPaymentError(event.error) : '';
        });
    }

    function switchRegisterTab(tabName) {
        document.querySelectorAll('.register-tab').forEach(function (tab) {
            tab.classList.toggle('active', tab.getAttribute('data-tab') === tabName);
        });
        document.querySelectorAll('.tab-content').forEach(function (content) {
            content.classList.remove('active');
        });
        if (tabName === 'customer') {
            document.getElementById('customerForm').classList.add('active');
        } else {
            document.getElementById('professionalForm').classList.add('active');
            mountProfessionalCard();
        }
    }

    function togglePassword(inputId, button) {
        const input = document.getElementById(inputId);
        const icon = button.querySelector('i');
        if (!input) {
            return;
        }
        if (input.type === 'password') {
            input.type = 'text';
            icon.classList.remove('fa-eye');
            icon.classList.add('fa-eye-slash');
        } else {
            input.type = 'password';
            icon.classList.remove('fa-eye-slash');
            icon.classList.add('fa-eye');
        }
    }

    async function getSetupIntentClientSecret() {
        const response = await fetch('/api/create-setup-intent-for-registration', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({
                email: document.querySelector('#professionalForm input[name="email"]').value,
                name: document.querySelector('#professionalForm input[name="name"]').value
            })
        });

        const data = await response.json().catch(function () { return {}; });
        if (!response.ok || data.error || !data.clientSecret) {
            throw new Error(window.webRegisterTranslations.paymentFailed);
        }
        return data.clientSecret;
    }

    document.addEventListener('DOMContentLoaded', function () {
        const stripeKey = @json(config('services.stripe.key'));
        const professionalForm = document.getElementById('professionalForm');

        if (professionalForm && stripeKey && window.Stripe) {
            professionalStripe = Stripe(stripeKey);
            if (professionalForm.classList.contains('active')) {
                mountProfessionalCard();
            }
        }

        if (professionalForm) {
            professionalForm.addEventListener('submit', async function (event) {
                event.preventDefault();
                const submitBtn = document.getElementById('professional-submit-btn');
                const errorsEl = document.getElementById('professional-card-errors');
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.textContent = window.webRegisterTranslations.processing;
                }
                try {
                    if (!professionalStripe) {
                        throw new Error(window.webRegisterTranslations.paymentFailed);
                    }
                    mountProfessionalCard();
                    const clientSecret = await getSetupIntentClientSecret();
                    const result = await professionalStripe.confirmCardSetup(clientSecret, {
                        payment_method: {
                            card: professionalCardElement,
                            billing_details: {
                                name: document.querySelector('#professionalForm input[name="name"]').value + ' ' + document.querySelector('#professionalForm input[name="surname"]').value,
                                email: document.querySelector('#professionalForm input[name="email"]').value,
                            },
                        },
                    });
                    if (result.error) {
                        if (errorsEl) {
                            errorsEl.textContent = friendlyPaymentError(result.error);
                        }
                        if (submitBtn) {
                            submitBtn.disabled = false;
                            submitBtn.textContent = window.webRegisterTranslations.createAccount;
                        }
                        return;
                    }
                    document.getElementById('professional_payment_method_id').value = result.setupIntent.payment_method;
                    professionalForm.submit();
                } catch (err) {
                    if (errorsEl) {
                        errorsEl.textContent = window.webRegisterTranslations.paymentFailed;
                    }
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.textContent = window.webRegisterTranslations.createAccount;
                    }
                }
            });
        }

        document.querySelectorAll('.register-tab').forEach(function (tab) {
            tab.addEventListener('click', function () {
                switchRegisterTab(this.getAttribute('data-tab'));
            });
        });

        const categorySelect = document.getElementById('professional_category');
        if (categorySelect) {
            categorySelect.addEventListener('change', function () {
                loadSubcategories(this.value, 'professional');
            });
        }

        @php
            $oldUserType = old('user_type');
            $oldCategoryId = old('category_id');
            $oldSubcategory1 = old('subcategory_1');
            $oldSubcategory2 = old('subcategory_2');
            $oldSubcategory3 = old('subcategory_3');
        @endphp
        @if($oldUserType)
            const oldUserType = @json($oldUserType);
            const oldCategoryId = @json($oldCategoryId);
            const restoreValues = {
                subcategory_1: @json($oldSubcategory1),
                subcategory_2: @json($oldSubcategory2),
                subcategory_3: @json($oldSubcategory3)
            };
            if (oldUserType === '3') {
                switchRegisterTab('professional');
                if (oldCategoryId) {
                    loadSubcategories(oldCategoryId, 'professional', restoreValues);
                }
            } else if (oldUserType === '2') {
                switchRegisterTab('customer');
            }
        @endif
    });
</script>
@endpush
