(function () {
  'use strict';
  const form = document.getElementById('subscriptionRequestForm');
  if (!form) return;
  const status = document.getElementById('requestStatus');
  const button = form.querySelector('button[type="submit"]');
  const bytes = new Uint8Array(16);
  crypto.getRandomValues(bytes);
  let key = Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');
  // Keep the same key after network errors, preventing duplicate submissions.
  let token = '';
  async function prepare() {
    const response = await fetch('submit-request.php', {credentials:'same-origin',cache:'no-store'});
    const data = await response.json();
    if (!response.ok || !data.token) throw new Error('Unable to initialise');
    token = data.token;
  }
  form.addEventListener('submit', async function (event) {
    event.preventDefault();
    if (!form.reportValidity()) return;
    button.disabled = true;
    status.textContent = 'Submitting your request…';
    try {
      if (!token) await prepare();
      const body = new FormData(form);
      body.set('token', token); body.set('request_key', key);
      const response = await fetch('submit-request.php', {method:'POST',body,credentials:'same-origin'});
      const data = await response.json();
      if (!response.ok) throw new Error(data.error || 'Submission failed. Please retry.');
      status.textContent = data.message + ' Your request reference is ' + data.reference + '. Please save this number. ' +
        (data.email_accepted ? 'A KYC invitation has been submitted for delivery to your email. Please check your inbox and spam folder. ' : 'The confirmation email could not be confirmed as sent. You can complete KYC using the link below or contact support with your reference. ');
      const link = document.createElement('a');
      link.href = data.kyc_url; link.textContent = 'Complete KYC';
      status.appendChild(link);
      status.setAttribute('tabindex','-1'); status.focus();
      button.textContent = 'Request received';
      window.location.assign('request-thank-you.php');
    } catch (error) {
      status.textContent = error instanceof SyntaxError ? 'The server did not return a valid confirmation. Please retry or contact support@manojpareek.in.' : (error.message === 'Failed to fetch' || error.message === 'Unable to initialise' ? 'Connection interrupted. Please retry on this page. If a request was saved, the same reference will be returned.' : error.message);
      button.disabled = false;
    }
  });
})();
