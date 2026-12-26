<div x-data="{
        isOpen: @entangle('isOpen'),
        resendTimer: @entangle('otpResendIn'),
        isAuthenticated: {{ Auth::guard('client')->check() ? 'true' : 'false' }},
        timerInterval: null,
        startTimer() {
            if (this.timerInterval) clearInterval(this.timerInterval);
            this.timerInterval = setInterval(() => {
                if (this.resendTimer > 0) {
                    this.resendTimer--;
                } else {
                    clearInterval(this.timerInterval);
                }
            }, 1000);
        }
     }"
     x-init="$watch('$wire.otpSent', val => { if (val) startTimer(); })"
     @otp-timer-reset.window="const d = Array.isArray($event.detail) ? $event.detail[0] : $event.detail; resendTimer = Number(d?.seconds ?? resendTimer); startTimer();"
     @keydown.escape.window="if (isAuthenticated) isOpen = false">

    {{-- Full-Page Flat Auth Screen (Matches Order Steps 1 & 3 — No Modal) --}}
    <div x-show="isOpen"
         x-cloak
         class="fixed inset-0 z-50 bg-white dark:bg-slate-950 overflow-y-auto font-sans">

        @php
            $isOnRegForm = ($tab === 'otp' && $otpVerified && $isRegister) || ($tab === 'password' && $pwdStep === 2 && $isRegister);
            $canGoBack = ($tab === 'otp' && ($otpSent || $otpVerified)) || ($tab === 'password' && $pwdStep === 2);

            $totalAuthSteps = $isOnRegForm ? 3 : 2;
            $activeAuthStep = match (true) {
                $isOnRegForm => 3,
                ($tab === 'otp' && $otpSent) || ($tab === 'password' && $pwdStep === 2) => 2,
                default => 1,
            };

            $headingTitle = match (true) {
                $isOnRegForm => 'تکمیل ثبت‌نام',
                $tab === 'otp' && $otpSent => 'کد تأیید پیامکی',
                $tab === 'password' && $pwdStep === 2 => 'رمز عبور',
                default => 'ورود یا ثبت‌نام',
            };

            $headingSubtitle = match (true) {
                $isOnRegForm => 'اطلاعات زیر را تکمیل کرده و وارد ثبت سفارش شوید',
                $tab === 'password' && $pwdStep === 2 => 'رمز عبور حساب ' . $username . ' را وارد کنید',
                default => null,
            };

            $usernameLabel = match ($usernameStrategy) {
                'mobile' => 'شماره همراه',
                'email_local', 'email' => 'ایمیل',
                'national_code' => 'کد ملی',
                default => 'شماره همراه یا نام کاربری',
            };
            $usernamePlaceholder = match ($usernameStrategy) {
                'mobile' => '0911xxxxxxx',
                'email_local', 'email' => 'name@example.com',
                'national_code' => '0012345678',
                default => '0911xxxxxxx',
            };
        @endphp

        @if($isOnRegForm && $hasDateField)
            @includeIf('partials.jalali-date-picker')
        @endif

        <div class="w-full max-w-3xl mx-auto min-h-dvh flex flex-col px-5 sm:px-8 py-5 sm:py-8">

            {{-- Minimal Flat Top Bar (Matches Order Steps 1 & 3) --}}
            <div class="flex items-center justify-between gap-4 pb-6 border-b border-slate-100 dark:border-slate-800/80">
                <div class="flex items-center gap-2.5 min-w-0">
                    @if($canGoBack)
                    <button type="button" wire:click="goBack"
                            class="w-9 h-9 -mr-2 rounded-full flex items-center justify-center text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-900 transition shrink-0"
                            title="مرحله قبل">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
                    </button>
                    @endif
                    <span class="text-sm sm:text-base font-black text-slate-900 dark:text-white truncate">
                        {{ $platformName ?? 'سامانه خدمات فنی' }}
                    </span>
                </div>

                @if(Auth::guard('client')->check())
                <button type="button" @click="isOpen = false"
                        class="text-xs font-medium text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400 transition shrink-0">
                    بستن
                </button>
                @endif
            </div>

            {{-- Clean Heading + Quiet Step Dash Indicator --}}
            <div class="pt-7 pb-6 space-y-3">
                <div class="flex items-center gap-1.5" aria-label="پیشرفت مراحل ورود">
                    @for($i = 1; $i <= $totalAuthSteps; $i++)
                        <span class="h-1 rounded-full transition-all {{ $i <= $activeAuthStep ? 'w-6 bg-indigo-600 dark:bg-indigo-500' : 'w-2 bg-slate-200 dark:bg-slate-800' }}"></span>
                    @endfor
                </div>

                <div class="space-y-1">
                    <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white tracking-tight">
                        {{ $headingTitle }}
                    </h1>
                    @if($headingSubtitle)
                    <p class="text-xs sm:text-sm text-slate-600 dark:text-slate-300">
                        {{ $headingSubtitle }}
                    </p>
                    @endif
                </div>
            </div>

            {{-- Mode Switch Tabs (only if mode === 'both' on step 1) --}}
            @if($mode === 'both' && !$isOnRegForm && !$otpSent && $pwdStep === 1)
            <div class="flex items-center gap-2 mb-6">
                <button type="button" wire:click="switchTab('otp')"
                        class="px-4 h-10 rounded-xl text-xs font-bold transition {{ $tab === 'otp' ? 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-300' : 'bg-slate-100 dark:bg-slate-900 text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white' }}">
                    ورود با پیامک
                </button>
                <button type="button" wire:click="switchTab('password')"
                        class="px-4 h-10 rounded-xl text-xs font-bold transition {{ $tab === 'password' ? 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-300' : 'bg-slate-100 dark:bg-slate-900 text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white' }}">
                    ورود با رمز عبور
                </button>
            </div>
            @endif

            {{-- Minimal Flat Alerts --}}
            @if($errorMessage)
            <div class="mb-5 text-xs sm:text-sm font-medium text-rose-600 dark:text-rose-400">
                {{ $errorMessage }}
            </div>
            @endif

            {{-- Main Form Body --}}
            <div class="flex flex-col flex-1">

                {{-- ------------------------------------------------------------- --}}
                {{-- 1. OTP FLOW                                                   --}}
                {{-- ------------------------------------------------------------- --}}
                @if($tab === 'otp')
                    @if(!$otpSent && !$otpVerified)
                        {{-- Step 1: Enter Phone --}}
                        <form wire:submit.prevent="sendOtp" class="flex flex-col flex-1">
                            <div class="space-y-2">
                                <label class="block text-xs font-medium text-slate-600 dark:text-slate-300">شماره همراه</label>
                                <input type="tel" wire:model="otpUsername" placeholder="0911xxxxxxx" dir="ltr" inputmode="tel" autofocus
                                       class="w-full h-12 px-4 rounded-xl bg-slate-100 dark:bg-slate-900 text-sm text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 font-sans text-right">
                            </div>

                            <div class="mt-auto pt-8" style="padding-bottom: env(safe-area-inset-bottom, 0px);">
                                <button type="submit"
                                        wire:loading.attr="disabled"
                                        wire:target="sendOtp"
                                        class="w-full h-12 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-75 active:scale-[0.99] text-white font-bold text-sm rounded-xl transition flex items-center justify-center gap-2">
                                    <span wire:loading.remove wire:target="sendOtp">ارسال کد تأیید</span>
                                    <span wire:loading.flex wire:target="sendOtp" class="items-center gap-2">
                                        <svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>
                                        <span>در حال ارسال...</span>
                                    </span>
                                </button>
                            </div>
                        </form>
                    @elseif($otpSent && !$otpVerified)
                        {{-- Step 2: Smart Multi-Box OTP Input (strictly follows auth.otp_length) --}}
                        <form wire:submit.prevent="verifyOtp" class="flex flex-col flex-1"
                              x-data="{
                                  len: {{ (int) $otpLength }},
                                  digits: Array({{ (int) $otpLength }}).fill(''),
                                  submitting: false,
                                  toEn(str) {
                                      const fa = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];
                                      const ar = ['٠','١','٢','٣','٤','٥','٦','٧','٨','٩'];
                                      return String(str || '').replace(/[۰-۹]/g, d => fa.indexOf(d)).replace(/[٠-٩]/g, d => ar.indexOf(d)).replace(/\D/g, '');
                                  },
                                  focusBox(i) {
                                      this.$nextTick(() => {
                                          const el = this.$refs['otpBox' + i];
                                          if (el) { el.focus(); el.select?.(); }
                                      });
                                  },
                                  syncAndMaybeSubmit() {
                                      const code = this.digits.join('');
                                      $wire.set('otpCode', code, false);
                                      if (code.length === this.len && !this.submitting) {
                                          this.submitting = true;
                                          $wire.verifyOtp().finally(() => { this.submitting = false; });
                                      }
                                  },
                                  handleInput(i, e) {
                                      const cleaned = this.toEn(e.target.value);
                                      if (!cleaned) {
                                          this.digits[i] = '';
                                          e.target.value = '';
                                          $wire.set('otpCode', this.digits.join(''), false);
                                          return;
                                      }
                                      if (cleaned.length > 1) {
                                          // Handle SMS autofill or multi-char input
                                          const chars = cleaned.slice(0, this.len).split('');
                                          for (let k = 0; k < this.len; k++) {
                                              this.digits[k] = chars[k] || '';
                                          }
                                          this.focusBox(Math.min(chars.length, this.len - 1));
                                          this.syncAndMaybeSubmit();
                                          return;
                                      }
                                      this.digits[i] = cleaned;
                                      e.target.value = cleaned;
                                      if (i < this.len - 1) {
                                          this.focusBox(i + 1);
                                      }
                                      this.syncAndMaybeSubmit();
                                  },
                                  handleKeydown(i, e) {
                                      if (e.key === 'Backspace') {
                                          if (this.digits[i]) {
                                              this.digits[i] = '';
                                              e.target.value = '';
                                              $wire.set('otpCode', this.digits.join(''), false);
                                          } else if (i > 0) {
                                              this.digits[i - 1] = '';
                                              this.focusBox(i - 1);
                                              $wire.set('otpCode', this.digits.join(''), false);
                                          }
                                          e.preventDefault();
                                      } else if (e.key === 'ArrowLeft' && i > 0) {
                                          this.focusBox(i - 1);
                                          e.preventDefault();
                                      } else if (e.key === 'ArrowRight' && i < this.len - 1) {
                                          this.focusBox(i + 1);
                                          e.preventDefault();
                                      }
                                  },
                                  handlePaste(e) {
                                      const pasted = this.toEn((e.clipboardData || window.clipboardData).getData('text'));
                                      if (!pasted) return;
                                      const chars = pasted.slice(0, this.len).split('');
                                      for (let k = 0; k < this.len; k++) {
                                          this.digits[k] = chars[k] || '';
                                      }
                                      this.focusBox(Math.min(chars.length, this.len - 1));
                                      this.syncAndMaybeSubmit();
                                  },
                                  resetBoxes() {
                                      this.digits = Array(this.len).fill('');
                                      this.submitting = false;
                                      $wire.set('otpCode', '', false);
                                      this.focusBox(0);
                                  }
                              }"
                              x-init="focusBox(0)"
                              @otp-reset-inputs.window="resetBoxes()">
                            <div class="space-y-5">
                                <div class="space-y-2.5">
                                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-300">کد تأیید</label>
                                    <div dir="ltr" class="flex items-center justify-between gap-2 sm:gap-2.5 max-w-md" @paste.prevent="handlePaste($event)">
                                        @for($d = 0; $d < (int) $otpLength; $d++)
                                            <input type="text"
                                                   x-ref="otpBox{{ $d }}"
                                                   :value="digits[{{ $d }}]"
                                                   @input="handleInput({{ $d }}, $event)"
                                                   @keydown="handleKeydown({{ $d }}, $event)"
                                                   @focus="$event.target.select()"
                                                   inputmode="numeric"
                                                   maxlength="{{ (int) $otpLength }}"
                                                   @if($d === 0) autocomplete="one-time-code" @else autocomplete="off" @endif
                                                   class="flex-1 min-w-0 h-13 sm:h-14 rounded-xl bg-slate-100 dark:bg-slate-900 text-center text-lg sm:text-xl font-black text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/60 font-sans transition">
                                        @endfor
                                    </div>
                                </div>

                                <div class="flex items-center justify-between text-xs max-w-md">
                                    <button type="button" wire:click="sendOtp"
                                            :disabled="resendTimer > 0"
                                            class="font-medium text-indigo-600 dark:text-indigo-300 disabled:text-slate-500 dark:disabled:text-slate-400 disabled:cursor-not-allowed transition">
                                        <span x-show="resendTimer <= 0">ارسال مجدد کد</span>
                                        <span x-show="resendTimer > 0">ارسال مجدد تا <span x-text="resendTimer"></span> ثانیه</span>
                                    </button>

                                    <button type="button" wire:click="resetOtp"
                                            class="font-medium text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400 transition">
                                        ویرایش شماره
                                    </button>
                                </div>
                            </div>

                            <div class="mt-auto pt-8 flex items-center gap-2.5" style="padding-bottom: env(safe-area-inset-bottom, 0px);">
                                <button type="submit"
                                        wire:loading.attr="disabled"
                                        wire:target="verifyOtp"
                                        class="flex-1 h-12 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-75 active:scale-[0.99] text-white font-bold text-sm rounded-xl transition flex items-center justify-center gap-2">
                                    <span wire:loading.remove wire:target="verifyOtp">تأیید و ادامه</span>
                                    <span wire:loading.flex wire:target="verifyOtp" class="items-center gap-2">
                                        <svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>
                                        <span>در حال بررسی...</span>
                                    </span>
                                </button>
                                <button type="button" wire:click="goBack"
                                        class="shrink-0 h-12 px-4 rounded-xl bg-slate-100 hover:bg-slate-200/80 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold inline-flex items-center justify-center gap-1 transition active:scale-[0.98]">
                                    <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
                                    <span>مرحله قبل</span>
                                </button>
                            </div>
                        </form>
                    @endif
                @endif

                {{-- ------------------------------------------------------------- --}}
                {{-- 2. PASSWORD LOGIN FLOW                                        --}}
                {{-- ------------------------------------------------------------- --}}
                @if($tab === 'password' && !$isRegister)
                    @if($pwdStep === 1)
                        <form wire:submit.prevent="checkPasswordStep" class="flex flex-col flex-1">
                            <div class="space-y-2">
                                <label class="block text-xs font-medium text-slate-600 dark:text-slate-300">{{ $usernameLabel }}</label>
                                <input type="text" wire:model="username" placeholder="{{ $usernamePlaceholder }}" dir="ltr" autofocus
                                       class="w-full h-12 px-4 rounded-xl bg-slate-100 dark:bg-slate-900 text-sm text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 font-sans text-right">
                            </div>

                            <div class="mt-auto pt-8" style="padding-bottom: env(safe-area-inset-bottom, 0px);">
                                <button type="submit"
                                        wire:loading.attr="disabled"
                                        wire:target="checkPasswordStep"
                                        class="w-full h-12 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-75 active:scale-[0.99] text-white font-bold text-sm rounded-xl transition flex items-center justify-center gap-2">
                                    <span>ادامه</span>
                                </button>
                            </div>
                        </form>
                    @else
                        <form wire:submit.prevent="loginWithPassword" class="flex flex-col flex-1">
                            <div class="space-y-2">
                                <label class="block text-xs font-medium text-slate-600 dark:text-slate-300">رمز عبور</label>
                                <input type="password" wire:model="password" placeholder="رمز عبور" dir="ltr" autofocus
                                       class="w-full h-12 px-4 rounded-xl bg-slate-100 dark:bg-slate-900 text-sm text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 font-sans text-right">
                            </div>

                            <div class="mt-auto pt-8 flex items-center gap-2.5" style="padding-bottom: env(safe-area-inset-bottom, 0px);">
                                <button type="submit"
                                        wire:loading.attr="disabled"
                                        wire:target="loginWithPassword"
                                        class="flex-1 h-12 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-75 active:scale-[0.99] text-white font-bold text-sm rounded-xl transition flex items-center justify-center gap-2">
                                    <span>ورود</span>
                                </button>
                                <button type="button" wire:click="goBack"
                                        class="shrink-0 h-12 px-4 rounded-xl bg-slate-100 hover:bg-slate-200/80 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold inline-flex items-center justify-center gap-1 transition active:scale-[0.98]">
                                    <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
                                    <span>مرحله قبل</span>
                                </button>
                            </div>
                        </form>
                    @endif
                @endif

                {{-- ------------------------------------------------------------- --}}
                {{-- 3. DYNAMIC REGISTRATION FORM (/user/settings/clients/forms)   --}}
                {{-- ------------------------------------------------------------- --}}
                @if($isOnRegForm)
                    <form wire:submit.prevent="completeRegistration" class="flex flex-col flex-1">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">

                            @if(!$viaOtp)
                            <div class="sm:col-span-2 space-y-1.5">
                                <label class="block text-xs font-medium text-slate-600 dark:text-slate-300">
                                    رمز عبور <span class="text-rose-500">*</span>
                                </label>
                                <input type="password" wire:model="registerPassword" placeholder="حداقل ۶ کاراکتر" dir="ltr"
                                       class="w-full h-12 px-4 rounded-xl bg-slate-100 dark:bg-slate-900 text-sm text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 font-sans text-right">
                                @error('registerPassword') <span class="text-[11px] text-rose-600 dark:text-rose-400 block">{{ $message }}</span> @enderror
                            </div>
                            @endif

                            @foreach($regFields as $field)
                                @php
                                    $fid = $field['id'];
                                    $fieldType = $field['type'] ?? 'text';
                                    $isRequired = !empty($field['required']);
                                    $widthClass = ($field['width'] ?? 'full') === '1/2' ? 'sm:col-span-1' : 'sm:col-span-2';
                                    $opts = \Modules\FieldService\App\Livewire\Customer\CustomerAuthModal::parseFieldOptions($field);
                                    $isMultiple = !empty($field['multiple']) || ($fieldType === 'checkbox' && !empty($opts));
                                @endphp

                                <div class="{{ $widthClass }} space-y-1.5">
                                    @if(!($fieldType === 'checkbox' && empty($opts)))
                                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-300">
                                        {{ $field['label'] ?? $fid }}
                                        @if($isRequired)<span class="text-rose-500">*</span>@endif
                                    </label>
                                    @endif

                                    @if($fieldType === 'textarea')
                                        <textarea wire:model="regData.{{ $fid }}" rows="3" placeholder="{{ $field['placeholder'] ?? '' }}"
                                                  class="w-full p-4 rounded-xl bg-slate-100 dark:bg-slate-900 text-sm text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 font-sans leading-relaxed"></textarea>

                                    @elseif($fieldType === 'date')
                                        <input type="text" wire:model="regData.{{ $fid }}" data-jdp-only-date
                                               placeholder="{{ $field['placeholder'] ?? '1403/01/01' }}"
                                               class="w-full h-12 px-4 rounded-xl bg-slate-100 dark:bg-slate-900 text-sm text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 font-sans">

                                    @elseif($fieldType === 'select')
                                        @if($isMultiple)
                                            <select wire:model="regData.{{ $fid }}" multiple
                                                    class="w-full min-h-[96px] p-3 rounded-xl bg-slate-100 dark:bg-slate-900 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40 font-sans">
                                                @foreach($opts as $okey => $oval)
                                                    <option value="{{ $okey }}">{{ $oval }}</option>
                                                @endforeach
                                            </select>
                                        @else
                                            <select wire:model="regData.{{ $fid }}"
                                                    class="w-full h-12 px-4 rounded-xl bg-slate-100 dark:bg-slate-900 text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40 font-sans">
                                                <option value="">{{ $field['placeholder'] ?? 'انتخاب کنید...' }}</option>
                                                @foreach($opts as $okey => $oval)
                                                    <option value="{{ $okey }}">{{ $oval }}</option>
                                                @endforeach
                                            </select>
                                        @endif

                                    @elseif($fieldType === 'radio')
                                        <div class="flex flex-wrap gap-3 pt-1">
                                            @foreach($opts as $okey => $oval)
                                                <label class="inline-flex items-center gap-2 px-3.5 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-900 cursor-pointer text-xs text-slate-800 dark:text-slate-200">
                                                    <input type="radio" wire:model="regData.{{ $fid }}" value="{{ $okey }}"
                                                           class="w-4 h-4 text-indigo-600 focus:ring-indigo-500/40">
                                                    <span>{{ $oval }}</span>
                                                </label>
                                            @endforeach
                                        </div>

                                    @elseif($fieldType === 'checkbox')
                                        @if(!empty($opts))
                                            <div class="flex flex-wrap gap-3 pt-1">
                                                @foreach($opts as $okey => $oval)
                                                    <label class="inline-flex items-center gap-2 px-3.5 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-900 cursor-pointer text-xs text-slate-800 dark:text-slate-200">
                                                        <input type="checkbox" wire:model="regData.{{ $fid }}" value="{{ $okey }}"
                                                               class="w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500/40">
                                                        <span>{{ $oval }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        @else
                                            <label class="inline-flex items-center gap-2.5 py-2 cursor-pointer text-xs sm:text-sm text-slate-700 dark:text-slate-200">
                                                <input type="checkbox" wire:model="regData.{{ $fid }}"
                                                       class="w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500/40">
                                                <span>{{ $field['label'] ?? $fid }} @if($isRequired)<span class="text-rose-500">*</span>@endif</span>
                                            </label>
                                        @endif

                                    @elseif($fieldType === 'select-province-city')
                                        <div class="grid grid-cols-2 gap-2.5"
                                             x-data="{
                                                 data: @js($allProvincesCities),
                                                 provinceOpen: false,
                                                 cityOpen: false,
                                                 provinceSearch: '',
                                                 citySearch: '',
                                                 selectedProvince: @entangle('regData.' . $fid . '.province'),
                                                 selectedCity: @entangle('regData.' . $fid . '.city'),
                                                 normalize(str) {
                                                     return String(str || '').replace(/ي/g, 'ی').replace(/ك/g, 'ک').trim().toLowerCase();
                                                 },
                                                 get provinces() {
                                                     const list = Object.keys(this.data || {});
                                                     const q = this.normalize(this.provinceSearch);
                                                     return q ? list.filter(p => this.normalize(p).includes(q)) : list;
                                                 },
                                                 get cities() {
                                                     const list = (this.data && this.data[this.selectedProvince]) ? this.data[this.selectedProvince] : [];
                                                     const q = this.normalize(this.citySearch);
                                                     return q ? list.filter(c => this.normalize(c).includes(q)) : list;
                                                 },
                                                 pickProvince(p) {
                                                     this.selectedProvince = p;
                                                     this.selectedCity = '';
                                                     this.provinceOpen = false;
                                                     this.provinceSearch = '';
                                                 },
                                                 pickCity(c) {
                                                     this.selectedCity = c;
                                                     this.cityOpen = false;
                                                     this.citySearch = '';
                                                 }
                                             }">
                                            <div class="relative" @click.outside="provinceOpen = false; provinceSearch = ''">
                                                <button type="button" @click="provinceOpen = !provinceOpen; cityOpen = false; if (provinceOpen) $nextTick(() => $refs.rpInput?.focus())"
                                                        class="w-full h-12 px-3.5 rounded-xl bg-slate-100 dark:bg-slate-900 text-xs font-medium text-slate-900 dark:text-white flex items-center justify-between gap-1.5 text-right focus:outline-none focus:ring-2 focus:ring-indigo-500/40">
                                                    <span class="truncate" x-text="selectedProvince || 'استان'"></span>
                                                    <svg class="w-4 h-4 text-slate-500 dark:text-slate-300 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>
                                                </button>
                                                <div x-show="provinceOpen" x-cloak class="absolute inset-x-0 top-full mt-1.5 z-50 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl overflow-hidden">
                                                    <div class="p-2 border-b border-slate-100 dark:border-slate-800">
                                                        <input x-ref="rpInput" type="text" x-model="provinceSearch" placeholder="جستجو..."
                                                               class="w-full h-9 px-3 rounded-lg bg-slate-100 dark:bg-slate-800 text-xs text-slate-900 dark:text-white focus:outline-none font-sans">
                                                    </div>
                                                    <ul class="max-h-48 overflow-y-auto py-1">
                                                        <template x-for="prov in provinces" :key="prov">
                                                            <li>
                                                                <button type="button" @click="pickProvince(prov)"
                                                                        class="w-full px-3 py-2 text-right text-xs text-slate-800 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800">
                                                                    <span x-text="prov"></span>
                                                                </button>
                                                            </li>
                                                        </template>
                                                    </ul>
                                                </div>
                                            </div>
                                            <div class="relative" @click.outside="cityOpen = false; citySearch = ''">
                                                <button type="button" @click="if (selectedProvince) { cityOpen = !cityOpen; provinceOpen = false; if (cityOpen) $nextTick(() => $refs.rcInput?.focus()); }"
                                                        :class="!selectedProvince ? 'opacity-60 cursor-not-allowed' : ''"
                                                        class="w-full h-12 px-3.5 rounded-xl bg-slate-100 dark:bg-slate-900 text-xs font-medium text-slate-900 dark:text-white flex items-center justify-between gap-1.5 text-right focus:outline-none focus:ring-2 focus:ring-indigo-500/40">
                                                    <span class="truncate" x-text="selectedCity || 'شهر'"></span>
                                                    <svg class="w-4 h-4 text-slate-500 dark:text-slate-300 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>
                                                </button>
                                                <div x-show="cityOpen" x-cloak class="absolute inset-x-0 top-full mt-1.5 z-50 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl overflow-hidden">
                                                    <div class="p-2 border-b border-slate-100 dark:border-slate-800">
                                                        <input x-ref="rcInput" type="text" x-model="citySearch" placeholder="جستجو..."
                                                               class="w-full h-9 px-3 rounded-lg bg-slate-100 dark:bg-slate-800 text-xs text-slate-900 dark:text-white focus:outline-none font-sans">
                                                    </div>
                                                    <ul class="max-h-48 overflow-y-auto py-1">
                                                        <template x-for="ct in cities" :key="ct">
                                                            <li>
                                                                <button type="button" @click="pickCity(ct)"
                                                                        class="w-full px-3 py-2 text-right text-xs text-slate-800 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800">
                                                                    <span x-text="ct"></span>
                                                                </button>
                                                            </li>
                                                        </template>
                                                    </ul>
                                                </div>
                                            </div>
                                        </div>
                                        @error("regData.{$fid}.province") <span class="text-[11px] text-rose-600 dark:text-rose-400 block">{{ $message }}</span> @enderror
                                        @error("regData.{$fid}.city") <span class="text-[11px] text-rose-600 dark:text-rose-400 block">{{ $message }}</span> @enderror

                                    @elseif($fieldType === 'file' || $fieldType === 'profile-photo')
                                        <input type="file" wire:model="regFiles.{{ $fid }}" accept="{{ $field['accept'] ?? '' }}"
                                               class="w-full text-xs text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-900 rounded-xl p-2 file:ml-3 file:py-2 file:px-3.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-indigo-600 file:text-white hover:file:bg-indigo-700 cursor-pointer font-sans">
                                        @error("regFiles.{$fid}") <span class="text-[11px] text-rose-600 dark:text-rose-400 block">{{ $message }}</span> @enderror

                                    @elseif($fieldType === 'email')
                                        <input type="email" wire:model="regData.{{ $fid }}" dir="ltr" placeholder="{{ $field['placeholder'] ?? 'name@example.com' }}"
                                               class="w-full h-12 px-4 rounded-xl bg-slate-100 dark:bg-slate-900 text-sm text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 font-sans text-right">

                                    @elseif($fieldType === 'number')
                                        <input type="number" wire:model="regData.{{ $fid }}" placeholder="{{ $field['placeholder'] ?? '' }}"
                                               class="w-full h-12 px-4 rounded-xl bg-slate-100 dark:bg-slate-900 text-sm text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 font-sans">

                                    @else
                                        <input type="{{ $fieldType === 'tel' ? 'tel' : 'text' }}" wire:model="regData.{{ $fid }}"
                                               placeholder="{{ $field['placeholder'] ?? '' }}"
                                               @if($fid === 'phone' || $fid === 'national_code' || $fieldType === 'tel') dir="ltr" @endif
                                               class="w-full h-12 px-4 rounded-xl bg-slate-100 dark:bg-slate-900 text-sm text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-indigo-500/40 font-sans {{ in_array($fid, ['phone', 'national_code'], true) || $fieldType === 'tel' ? 'text-right' : '' }}">
                                    @endif

                                    @if(!in_array($fieldType, ['select-province-city', 'file', 'profile-photo'], true))
                                        @error("regData.{$fid}") <span class="text-[11px] text-rose-600 dark:text-rose-400 block">{{ $message }}</span> @enderror
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        <div class="mt-auto pt-8 flex items-center gap-2.5" style="padding-bottom: env(safe-area-inset-bottom, 0px);">
                            <button type="submit"
                                    wire:loading.attr="disabled"
                                    wire:target="completeRegistration"
                                    class="flex-1 h-12 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-75 active:scale-[0.99] text-white font-bold text-sm rounded-xl transition flex items-center justify-center gap-2">
                                <span wire:loading.remove wire:target="completeRegistration">ثبت‌نام و ادامه</span>
                                <span wire:loading.flex wire:target="completeRegistration" class="items-center gap-2">
                                    <svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>
                                    <span>در حال ثبت...</span>
                                </span>
                            </button>
                            <button type="button" wire:click="goBack"
                                    class="shrink-0 h-12 px-4 rounded-xl bg-slate-100 hover:bg-slate-200/80 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold inline-flex items-center justify-center gap-1 transition active:scale-[0.98]">
                                <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
                                <span>مرحله قبل</span>
                            </button>
                        </div>
                    </form>
                @endif

            </div>
        </div>
    </div>
</div>
