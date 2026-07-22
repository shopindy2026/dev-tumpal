import { evaluatePasswordStrength, meetsPasswordBaseline } from '@/lib/passwordStrength';

document.addEventListener('DOMContentLoaded', () => {
  const passwordInput = document.querySelector<HTMLInputElement>('#password');
  const passwordWarning = document.querySelector<HTMLElement>('#password-warning');
  const emailInput = document.querySelector<HTMLInputElement>('#email');

  if (!passwordInput || !passwordWarning) {
    return;
  }

  let updateSequence = 0;
  let updateTimeout: number | undefined;

  const updateWarning = () => {
    window.clearTimeout(updateTimeout);
    const password = passwordInput.value;
    const sequence = ++updateSequence;

    if (!meetsPasswordBaseline(password)) {
      passwordWarning.hidden = true;

      return;
    }

    updateTimeout = window.setTimeout(() => {
      void evaluatePasswordStrength(password, [emailInput?.value ?? ''])
        .then((strength) => {
          if (sequence === updateSequence) {
            passwordWarning.hidden = strength?.isWeak !== true;
          }
        });
    }, 180);
  };

  passwordInput.addEventListener('input', updateWarning);
  emailInput?.addEventListener('input', updateWarning);
});
