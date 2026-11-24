'use strict';
// The server remains authoritative; this timer only indicates when the resend button can be used.
for (const block of document.querySelectorAll('[data-resend-timer]')) {
  const label = block.querySelector('[data-countdown-label]');
  const button = block.querySelector('[data-resend-button]');
  const initial = Math.max(0, Number.parseInt(block.getAttribute('data-remaining') || '0', 10) || 0);
  const readyAt = Date.now() + initial * 1000;
  let timer;
  function draw() {
    const remaining = Math.max(0, Math.ceil((readyAt - Date.now()) / 1000));
    if (label) {
      const display = String(Math.floor(remaining / 60)).padStart(2, '0') + ':' + String(remaining % 60).padStart(2, '0');
      label.textContent = remaining ? 'ارسال مجدد تا ' + display : 'اکنون می‌توانید کد جدید درخواست کنید.';
    }
    if (button) button.disabled = remaining !== 0;
    if (remaining === 0 && timer) clearInterval(timer);
  }
  draw();
  if (initial > 0) timer = setInterval(draw, 1000);
}
