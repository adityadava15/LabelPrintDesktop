(function () {
  'use strict';

  var PILL_SEQUENCE = [0, 1, 2, 1];
  var MIN_LOADING_MS = 1600;
  var PILL_STEP_MS = 320;

  var pillIntervalId = null;
  var pillStepIndex = 0;
  var activeAbortController = null;
  var activeLoadingToken = 0;

  var formPanelEl = document.getElementById('formPanel');
  var loginFormEl = document.getElementById('loginForm');
  var formAlertEl = document.getElementById('formAlert');
  var forgotAlertEl = document.getElementById('forgotAlert');
  var modeToggleEl = document.getElementById('offlineModeToggle');
  var formSubtitleEl = document.getElementById('formSubtitle');
  var usernameInputEl = document.getElementById('username');
  var passwordInputEl = document.getElementById('password');
  var rememberInputEl = document.getElementById('rememberInput');
  var submitBtnEl = document.getElementById('loginSubmitBtn');
  var forgotLinkEl = document.getElementById('forgotLink');
  var cancelLoadingBtnEl = document.getElementById('cancelLoadingBtn');
  var loadingGreetingEl = document.getElementById('loadingGreeting');
  var loadingSubtitleEl = document.getElementById('loadingSubtitle');
  var pillEls = Array.prototype.slice.call(document.querySelectorAll('[data-pill-index]'));

  function formatDisplayName(rawName, isOffline) {
    var trimmed = String(rawName || '').trim();
    if (!trimmed) {
      return isOffline ? 'Operator' : 'User';
    }
    var base = trimmed.indexOf('@') !== -1 ? trimmed.split('@')[0].trim() : trimmed;
    var parts = base.split(/[._\-+\s]+/);
    var token = '';
    for (var i = 0; i < parts.length; i++) {
      if (parts[i]) {
        token = parts[i];
        break;
      }
    }
    if (!token) token = base;
    return token.charAt(0).toUpperCase() + token.slice(1);
  }

  function showAlert(message, type) {
    if (!formAlertEl) return;
    formAlertEl.textContent = message;
    formAlertEl.className = 'form-alert';
    if (type === 'info') formAlertEl.classList.add('is-info');
    if (type === 'success') formAlertEl.classList.add('is-success');
    formAlertEl.hidden = false;
  }

  function hideAlert() {
    if (!formAlertEl) return;
    formAlertEl.hidden = true;
    formAlertEl.textContent = '';
  }

  function syncModeState() {
    var isOffline = !!(modeToggleEl && modeToggleEl.checked);
    if (formSubtitleEl) {
      formSubtitleEl.textContent = isOffline
        ? 'Offline mode \u2014 Custom Print without database'
        : 'Sign in to your account';
    }
    if (usernameInputEl) {
      usernameInputEl.disabled = isOffline;
      usernameInputEl.required = !isOffline;
      usernameInputEl.placeholder = isOffline ? 'Not required in offline mode' : 'Username';
    }
    if (passwordInputEl) {
      passwordInputEl.disabled = isOffline;
      passwordInputEl.required = !isOffline;
      passwordInputEl.placeholder = isOffline ? 'Not required in offline mode' : 'Password';
    }
    if (submitBtnEl) {
      submitBtnEl.textContent = isOffline ? 'Enter Offline Mode' : 'Log in';
    }
    if (forgotLinkEl) {
      forgotLinkEl.classList.toggle('is-disabled', isOffline);
      forgotLinkEl.setAttribute('aria-disabled', isOffline ? 'true' : 'false');
      if (isOffline && forgotAlertEl) {
        forgotAlertEl.hidden = true;
      }
    }
  }

  function setActivePill(pillIndex) {
    for (var i = 0; i < pillEls.length; i++) {
      pillEls[i].classList.toggle('is-active', i === pillIndex);
    }
  }

  function startPillAnimation() {
    stopPillAnimation();
    pillStepIndex = 0;
    setActivePill(PILL_SEQUENCE[pillStepIndex]);

    pillIntervalId = window.setInterval(function () {
      pillStepIndex = (pillStepIndex + 1) % PILL_SEQUENCE.length;
      setActivePill(PILL_SEQUENCE[pillStepIndex]);
    }, PILL_STEP_MS);
  }

  function stopPillAnimation() {
    if (pillIntervalId !== null) {
      window.clearInterval(pillIntervalId);
      pillIntervalId = null;
    }
    setActivePill(0);
  }

  function showLoadingState(displayName, isOffline) {
    if (!formPanelEl) return;

    if (loadingGreetingEl) {
      loadingGreetingEl.textContent = 'Halo ' + (displayName || (isOffline ? 'Operator' : 'User'));
    }
    if (loadingSubtitleEl) {
      loadingSubtitleEl.textContent = isOffline
        ? 'Memuat sesi lokal (Offline)...'
        : 'Memuat sesi login Anda...';
    }
    if (cancelLoadingBtnEl) {
      cancelLoadingBtnEl.hidden = false;
      cancelLoadingBtnEl.disabled = false;
    }
    if (submitBtnEl) {
      submitBtnEl.disabled = true;
    }

    formPanelEl.classList.add('is-loading');
    formPanelEl.setAttribute('aria-busy', 'true');
    startPillAnimation();
  }

  function hideLoadingState() {
    if (!formPanelEl) return;

    formPanelEl.classList.remove('is-loading');
    formPanelEl.setAttribute('aria-busy', 'false');
    if (submitBtnEl) {
      submitBtnEl.disabled = false;
    }
    if (cancelLoadingBtnEl) {
      cancelLoadingBtnEl.hidden = false;
      cancelLoadingBtnEl.disabled = false;
    }
    stopPillAnimation();
  }

  function cancelPendingLogin() {
    activeLoadingToken += 1;
    if (activeAbortController) {
      activeAbortController.abort();
      activeAbortController = null;
    }
    hideLoadingState();
  }

  function waitMs(ms, signal) {
    return new Promise(function (resolve, reject) {
      var timer = window.setTimeout(resolve, ms);
      if (signal) {
        signal.addEventListener(
          'abort',
          function () {
            window.clearTimeout(timer);
            var err = new Error('Cancelled');
            err.name = 'AbortError';
            reject(err);
          },
          { once: true }
        );
      }
    });
  }

  function handleFormSubmit(event) {
    event.preventDefault();
    hideAlert();
    if (forgotAlertEl) {
      forgotAlertEl.hidden = true;
    }

    var username = usernameInputEl ? usernameInputEl.value.trim() : '';
    var password = passwordInputEl ? passwordInputEl.value : '';
    var remember = !!(rememberInputEl && rememberInputEl.checked);
    var isOffline = !!(modeToggleEl && modeToggleEl.checked);

    if (!isOffline && (!username || !password)) {
      showAlert('Username dan password wajib diisi.', 'error');
      return;
    }

    if (typeof window.fetch !== 'function' || typeof window.AbortController !== 'function') {
      loginFormEl.submit();
      return;
    }

    var token = ++activeLoadingToken;
    if (activeAbortController) {
      activeAbortController.abort();
    }
    var controller = new window.AbortController();
    activeAbortController = controller;

    var initialName = formatDisplayName(username, isOffline);
    showLoadingState(initialName, isOffline);

    var endpoint = (loginFormEl && loginFormEl.getAttribute('data-auth-endpoint')) || 'Login1.php';
    var minTimerPromise = waitMs(MIN_LOADING_MS, controller.signal);

    var fetchPromise = window.fetch(endpoint, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json'
      },
      body: JSON.stringify({
        username: username,
        password: password,
        remember: remember,
        offline_mode: isOffline
      }),
      signal: controller.signal
    }).then(function (response) {
      return response.text().then(function (rawText) {
        var parsed = null;
        try {
          parsed = rawText ? JSON.parse(rawText) : null;
        } catch (e) {
          parsed = null;
        }
        return {
          ok: response.ok,
          status: response.status,
          data: parsed
        };
      });
    });

    fetchPromise.then(function (authResult) {
      if (token !== activeLoadingToken) return null;

      if (authResult.ok && authResult.data && authResult.data.success && authResult.data.user && authResult.data.user.name && loadingGreetingEl) {
        var resolvedName = formatDisplayName(authResult.data.user.name, isOffline);
        loadingGreetingEl.textContent = 'Halo ' + resolvedName;
      }

      return minTimerPromise.then(function () {
        if (token !== activeLoadingToken) return;

        if (authResult.ok && authResult.data && authResult.data.success) {
          if (cancelLoadingBtnEl) {
            cancelLoadingBtnEl.disabled = true;
            cancelLoadingBtnEl.hidden = true;
          }
          if (loadingSubtitleEl) {
            loadingSubtitleEl.textContent = 'Membuka ruang kerja...';
          }
          var redirectUrl = authResult.data.redirectUrl || 'index.php';
          window.setTimeout(function () {
            if (token === activeLoadingToken) {
              window.location.href = redirectUrl;
            }
          }, 180);
          return;
        }

        hideLoadingState();
        var errMsg = (authResult.data && authResult.data.error)
          ? authResult.data.error
          : 'Username atau password salah!';
        showAlert(errMsg, 'error');
      });
    }).catch(function (err) {
      if (err && err.name === 'AbortError') {
        return;
      }
      if (token !== activeLoadingToken) return;

      minTimerPromise.then(function () {
        if (token !== activeLoadingToken) return;
        hideLoadingState();
        showAlert('Gagal menghubungi server lokal aplikasi. Silakan coba lagi.', 'error');
      }).catch(function () {});
    }).finally(function () {
      if (activeAbortController === controller) {
        activeAbortController = null;
      }
    });
  }

  function bindEvents() {
    if (modeToggleEl) {
      modeToggleEl.addEventListener('change', syncModeState);
      syncModeState();
    }

    if (loginFormEl) {
      loginFormEl.addEventListener('submit', handleFormSubmit);
    }

    if (cancelLoadingBtnEl) {
      cancelLoadingBtnEl.addEventListener('click', cancelPendingLogin);
    }

    if (forgotLinkEl && forgotAlertEl) {
      forgotLinkEl.addEventListener('click', function (e) {
        e.preventDefault();
        if (modeToggleEl && modeToggleEl.checked) {
          return;
        }
        forgotAlertEl.hidden = !forgotAlertEl.hidden;
      });
    }

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && formPanelEl && formPanelEl.classList.contains('is-loading')) {
        cancelPendingLogin();
      }
    });
  }

  window.PrintBarcodeLogin = {
    showLoading: function (username, isOffline) {
      showLoadingState(formatDisplayName(username || 'Adit', !!isOffline), !!isOffline);
    },
    hideLoading: function () {
      cancelPendingLogin();
    },
    setConnectionMode: function (mode) {
      if (!modeToggleEl) return;
      modeToggleEl.checked = String(mode).toLowerCase() === 'offline';
      syncModeState();
    }
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bindEvents);
  } else {
    bindEvents();
  }
})();
