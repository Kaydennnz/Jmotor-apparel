<button type="button" class="password-toggle-button" data-password-toggle
        aria-label="Show password" aria-controls="{{ $id }}">
    <svg data-password-eye-slash viewBox="0 0 24 24" aria-hidden="true">
        <path d="m3 3 18 18"></path>
        <path d="M10.6 5.2A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a17.5 17.5 0 0 1-3.1 3.9M6.2 6.2C3.5 8.1 2 12 2 12s3.6 7 10 7a10.7 10.7 0 0 0 3.1-.5"></path>
        <path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"></path>
    </svg>
    <svg data-password-eye-open viewBox="0 0 24 24" aria-hidden="true" style="display: none;">
        <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"></path>
        <circle cx="12" cy="12" r="3"></circle>
    </svg>
</button>

@pushOnce('scripts', 'password-toggle')
    <style>
        .password-toggle-wrap {
            position: relative;
            display: block;
        }

        .password-toggle-wrap input {
            padding-right: 2.75rem !important;
        }

        .password-toggle-button {
            position: absolute;
            top: 50%;
            right: 0.5rem;
            display: grid;
            width: 2rem;
            height: 2rem;
            padding: 0;
            transform: translateY(-50%);
            place-items: center;
            border: 0;
            border-radius: 4px;
            background: transparent;
            color: #53635a;
            cursor: pointer;
        }

        .password-toggle-button:hover {
            color: #233b2f;
        }

        .password-toggle-button:focus-visible {
            outline: 2px solid currentColor;
            outline-offset: 2px;
        }

        .password-toggle-button svg {
            width: 1.15rem;
            height: 1.15rem;
            fill: none;
            stroke: currentColor;
            stroke-width: 1.8;
            stroke-linecap: round;
            stroke-linejoin: round;
        }
    </style>
    <script>
        (() => {
            const holdThresholdMs = 200;
            const clickVisibilityMs = 2000;

            const setPasswordVisibility = (button, input, isVisible) => {
                input.type = isVisible ? 'text' : 'password';
                button.setAttribute('aria-label', isVisible ? 'Hide password' : 'Show password');
                button.querySelector('[data-password-eye-slash]').style.display = isVisible ? 'none' : 'inline';
                button.querySelector('[data-password-eye-open]').style.display = isVisible ? 'inline' : 'none';
            };

            document.querySelectorAll('[data-password-toggle]').forEach((button) => {
                const input = document.getElementById(button.getAttribute('aria-controls'));
                if (!input) return;

                let hideTimer;
                let pointerId = null;
                let pointerStartedAt = 0;
                let keyDownAt = 0;
                let keyDownKey = null;
                let ignoreKeyboardClick = false;
                let ignorePointerClick = false;

                const clearHideTimer = () => {
                    window.clearTimeout(hideTimer);
                };
                const hidePassword = () => {
                    clearHideTimer();
                    setPasswordVisibility(button, input, false);
                };
                const finishPress = (startedAt) => {
                    if (performance.now() - startedAt >= holdThresholdMs) {
                        hidePassword();
                        return;
                    }

                    clearHideTimer();
                    hideTimer = window.setTimeout(hidePassword, clickVisibilityMs);
                };
                const showForClick = () => {
                    clearHideTimer();
                    setPasswordVisibility(button, input, true);
                    hideTimer = window.setTimeout(hidePassword, clickVisibilityMs);
                };

                setPasswordVisibility(button, input, false);

                button.addEventListener('pointerdown', (event) => {
                    if (event.button !== 0 || pointerId !== null) return;

                    pointerId = event.pointerId;
                    pointerStartedAt = performance.now();
                    ignorePointerClick = true;
                    clearHideTimer();
                    setPasswordVisibility(button, input, true);
                    button.setPointerCapture(event.pointerId);
                });

                button.addEventListener('pointerup', (event) => {
                    if (event.pointerId !== pointerId) return;

                    pointerId = null;
                    finishPress(pointerStartedAt);
                    window.setTimeout(() => {
                        ignorePointerClick = false;
                    }, 0);
                });

                button.addEventListener('pointercancel', (event) => {
                    if (event.pointerId !== pointerId) return;

                    pointerId = null;
                    hidePassword();
                    window.setTimeout(() => {
                        ignorePointerClick = false;
                    }, 0);
                });

                button.addEventListener('keydown', (event) => {
                    if (event.repeat || (event.key !== ' ' && event.key !== 'Enter')) return;

                    event.preventDefault();
                    keyDownKey = event.key;
                    keyDownAt = performance.now();
                    ignoreKeyboardClick = true;
                    clearHideTimer();
                    setPasswordVisibility(button, input, true);
                });

                button.addEventListener('keyup', (event) => {
                    if (event.key !== keyDownKey) return;

                    keyDownKey = null;
                    finishPress(keyDownAt);
                    window.setTimeout(() => {
                        ignoreKeyboardClick = false;
                    }, 0);
                });

                button.addEventListener('blur', () => {
                    if (keyDownKey === null) return;

                    keyDownKey = null;
                    hidePassword();
                });

                button.addEventListener('click', (event) => {
                    if (event.detail !== 0 || ignoreKeyboardClick || ignorePointerClick) return;

                    showForClick();
                });

                window.addEventListener('blur', () => {
                    if (pointerId !== null || keyDownKey !== null) {
                        pointerId = null;
                        keyDownKey = null;
                        hidePassword();
                    }
                });
            });
        })();
    </script>
@endPushOnce
