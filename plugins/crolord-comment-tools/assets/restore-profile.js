(function () {
  'use strict';
  var form = document.currentScript && document.currentScript.closest('form');
  if (!form || typeof MutationObserver === 'undefined') return;

  var avatar, imageURL;
  try {
    avatar = JSON.parse(window.sessionStorage.getItem('fieldnotes-comment-verified-avatar'));
    if (!avatar || avatar.expires <= Date.now()) return;
    imageURL = new URL(avatar.url);
    if (imageURL.protocol !== 'https:' && imageURL.protocol !== 'http:') return;
  } catch (error) {
    return;
  }

  // The browser can paint a streamed article before its form has fully parsed.
  form.classList.add('fct-profile-restoring');
  var observer = new MutationObserver(restore);
  observer.observe(form, { childList: true, subtree: true });
  document.addEventListener('DOMContentLoaded', stop, { once: true });

  function stop() {
    observer.disconnect();
    form.classList.remove('fct-profile-restoring');
  }

  function restore() {
    if (!form.querySelector('.fct-composer-shell')) return;
    stop();
    var profile = form.querySelector('.fct-avatar-profile');
    var author = form.querySelector('input[name="author"]');
    var email = form.querySelector('input[name="email"]');
    var edit = profile && profile.querySelector('.fct-identity-edit');
    if (!author || !email || !edit) return;

    var address, name;
    try {
      var manual = window.localStorage.getItem('fieldnotes-comment-avatar') || profile.dataset.fctManual;
      if (manual && manual !== 'auto') return;
      address = email.value !== email.defaultValue ? email.value : window.localStorage.getItem('fieldnotes-comment-email') || email.value;
      name = author.value !== author.defaultValue ? author.value : window.localStorage.getItem('fieldnotes-comment-author') || author.value;
    } catch (error) {
      return;
    }
    if (avatar.email !== address.trim().toLowerCase() || !name.trim()) return;
    author.value = author.maxLength > 0 ? name.slice(0, author.maxLength) : name;
    email.value = email.maxLength > 0 ? address.slice(0, email.maxLength) : address;
    if (!author.validity.valid || !email.validity.valid) return;

    var authorRow = author.closest('.comment-form-author');
    var emailRow = email.closest('.comment-form-email');
    var preview = profile.querySelector('.fct-avatar-preview');
    var status = profile.querySelector('.fct-avatar-status');
    var note = profile.querySelector('.fct-avatar-note');
    if (!authorRow || !emailRow || !preview || !status || !note) return;

    profile.dataset.state = 'found';
    form.fctRestoredProfile = { email: avatar.email, url: imageURL.href };
    preview.src = imageURL.href;
    status.textContent = author.value.trim();
    note.textContent = profile.dataset.fctVerifiedNote;
    authorRow.hidden = emailRow.hidden = true;
    form.classList.add('fct-identity-compact');
    edit.hidden = false;
    edit.setAttribute('aria-expanded', 'false');

    // Keep the native form editable if the external editor script is still loading.
    edit.addEventListener('click', function () {
      if (form.classList.contains('fct-comment-form')) return;
      form.dataset.fctEditingProfile = 'true';
      form.classList.remove('fct-identity-compact');
      authorRow.hidden = emailRow.hidden = false;
      edit.hidden = true;
      author.focus({ preventScroll: true });
    }, { once: true });
  }
}());
