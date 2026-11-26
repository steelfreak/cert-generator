(() => {
  'use strict';

  const claimForm = document.querySelector('form[action="claim.php"]');
  if (!claimForm) {
    return;
  }

  const eventSelect = claimForm.querySelector('#event_id');
  const dateInput = claimForm.querySelector('#event_date');
  const emailInput = claimForm.querySelector('#email');
  const submitBtn = claimForm.querySelector('button[type="submit"]');

  const storageKey = 'certportal_claim_draft_v1';

  try {
    const savedRaw = window.sessionStorage.getItem(storageKey);
    if (savedRaw) {
      const saved = JSON.parse(savedRaw);
      if (eventSelect && !eventSelect.value && saved.event_id) {
        eventSelect.value = String(saved.event_id);
      }
      if (dateInput && !dateInput.value && saved.event_date) {
        dateInput.value = String(saved.event_date);
      }
      if (emailInput && !emailInput.value && saved.email) {
        emailInput.value = String(saved.email);
      }
    }
  } catch (_) {
    // Ignore storage access restrictions
  }

  function persistDraft() {
    try {
      window.sessionStorage.setItem(storageKey, JSON.stringify({
        event_id: eventSelect ? eventSelect.value : '',
        event_date: dateInput ? dateInput.value : '',
        email: emailInput ? emailInput.value.trim() : '',
      }));
    } catch (_) {
      // Ignore storage access restrictions
    }
  }

  eventSelect?.addEventListener('change', persistDraft);
  dateInput?.addEventListener('change', persistDraft);
  emailInput?.addEventListener('input', persistDraft);

  claimForm.addEventListener('submit', (e) => {
    persistDraft();

    const hasEvent = Boolean(eventSelect && eventSelect.value.trim() !== '');
    const hasDate = Boolean(dateInput && /^\d{4}-\d{2}-\d{2}$/.test(dateInput.value.trim()));
    const emailVal = emailInput ? emailInput.value.trim() : '';
    const hasEmail = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal);

    if (!hasEvent || !hasDate || !hasEmail) {
      e.preventDefault();
      claimForm.classList.add('was-validated');
      if (!hasEvent) {
        eventSelect?.focus();
      } else if (!hasDate) {
        dateInput?.focus();
      } else {
        emailInput?.focus();
      }
      return;
    }

    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.textContent = 'Generating Certificate...';
    }
  });
})();