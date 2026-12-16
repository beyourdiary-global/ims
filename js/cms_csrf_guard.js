/*
 * Shared CSRF guard for the CMS.
 *
 * Two jobs:
 * 1. Keep every token field on a long-lived page in sync with the current
 *    session. A tab opened before another tab re-logged-in keeps submitting a
 *    token that no longer matches; refreshing only the active tab never fixes
 *    the stale one. Refresh on focus / visibility change instead.
 * 2. Retry exactly once when a write comes back with the machine-readable
 *    CSRF_INVALID code. Message text is deliberately NOT used as a trigger.
 *
 * Server-side validation is unchanged: every write still needs the current
 * session token. This file only refreshes that token and re-sends a request
 * that the server rejected before performing any write.
 */
(function () {
  "use strict";

  if (window.__cmsCsrfGuardLoaded) {
    return;
  }
  window.__cmsCsrfGuardLoaded = true;

  var config = window.CMSCsrfGuardConfig || {};
  var endpoint = String(config.endpoint || "/csrf_token.php");
  var expectedUserId = Number(config.userId || 0);
  var retryFlag = "__cmsCsrfRetried";
  var holders = [];
  var inFlight = null;
  var identityMismatch = false;
  var nativeFetch = window.fetch;
  var pageLoadedAt = Date.now();

  function isCsrfFieldName(name) {
    return /csrf/i.test(String(name || ""));
  }

  function isTokenError(payload) {
    return !!payload && (
      payload.code === "CSRF_INVALID" || payload.code === "CSRF_STALE"
    );
  }

  function currentToken() {
    var inputs = document.getElementsByTagName("input");
    for (var i = 0; i < inputs.length; i++) {
      if (isCsrfFieldName(inputs[i].name)) {
        return String(inputs[i].value || "");
      }
    }
    return "";
  }

  function applyToken(token) {
    if (!token || typeof token !== "string") {
      return;
    }

    var inputs = document.getElementsByTagName("input");
    for (var i = 0; i < inputs.length; i++) {
      if (isCsrfFieldName(inputs[i].name)) {
        inputs[i].value = token;
      }
    }

    if (window.taskBoardConfig && typeof window.taskBoardConfig === "object") {
      window.taskBoardConfig.csrfToken = token;
    }

    for (var j = 0; j < holders.length; j++) {
      try {
        holders[j](token);
      } catch (error) {
        // A broken holder must not break token refresh for the rest of the page.
      }
    }
  }

  function notify(message) {
    if (typeof window.showNotification === "function") {
      window.showNotification(message, "error");
    }
  }

  function refreshToken(force) {
    if (typeof nativeFetch !== "function") {
      return Promise.resolve(currentToken());
    }
    if (inFlight) {
      return inFlight;
    }
    if (!force && Date.now() - lastRefreshAt < 3000) {
      return Promise.resolve(currentToken());
    }

    inFlight = nativeFetch(endpoint, {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Accept": "application/json",
        "X-Requested-With": "XMLHttpRequest",
        "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8"
      },
      body: "cms_csrf_refresh=1"
    })
      .then(function (response) {
        if (!response.ok) {
          return null;
        }
        return response.json();
      })
      .then(function (data) {
        if (!data || !data.ok || !data.csrf_token) {
          return null;
        }
        if (expectedUserId > 0 && Number(data.user_id || 0) !== expectedUserId) {
          identityMismatch = true;
          notify("Your sign-in changed in another tab. Reload this page before continuing.");
          return null;
        }
        applyToken(data.csrf_token);
        lastRefreshAt = Date.now();
        return data.csrf_token;
      })
      .catch(function () {
        return null;
      })
      .then(function (token) {
        inFlight = null;
        return token;
      });

    return inFlight;
  }

  var lastRefreshAt = 0;

  function updateBodyToken(body, token) {
    if (typeof FormData !== "undefined" && body instanceof FormData) {
      body.forEach(function (value, key) {
        if (isCsrfFieldName(key)) {
          body.set(key, token);
        }
      });
      return body;
    }

    if (typeof URLSearchParams !== "undefined" && body instanceof URLSearchParams) {
      body.forEach(function (value, key) {
        if (isCsrfFieldName(key)) {
          body.set(key, token);
        }
      });
      return body;
    }

    if (typeof body === "string") {
      return body.replace(
        /([?&])([^&=]*csrf[^&=]*)=[^&]*/gi,
        function (match, separator, key) {
          return separator + key + "=" + encodeURIComponent(token);
        }
      );
    }

    if (body && typeof body === "object") {
      for (var key in body) {
        if (Object.prototype.hasOwnProperty.call(body, key) && isCsrfFieldName(key)) {
          body[key] = token;
        }
      }
    }

    return body;
  }

  function canRetry(init) {
    return !!init
      && !init[retryFlag]
      && String(init.method || "GET").toUpperCase() === "POST";
  }

  if (typeof nativeFetch === "function") {
    window.fetch = function (input, init) {
      var request = nativeFetch.apply(this, arguments);

      if (!canRetry(init)) {
        return request;
      }

      return request.then(function (response) {
        var contentType = "";
        if (response.headers && typeof response.headers.get === "function") {
          contentType = String(response.headers.get("content-type") || "");
        }
        if (contentType.indexOf("json") === -1) {
          return response;
        }

        return response.clone().json()
          .then(function (payload) {
            if (!isTokenError(payload)) {
              return response;
            }

            return refreshToken(true).then(function (token) {
              if (!token || identityMismatch) {
                return response;
              }

              var nextInit = init;
              if (init.body && typeof init.body === "object"
                && !(typeof FormData !== "undefined" && init.body instanceof FormData)
                && !(typeof URLSearchParams !== "undefined" && init.body instanceof URLSearchParams)) {
                nextInit = {};
                for (var key in init) {
                  if (Object.prototype.hasOwnProperty.call(init, key)) {
                    nextInit[key] = init[key];
                  }
                }
              }
              nextInit[retryFlag] = true;
              nextInit.body = updateBodyToken(nextInit.body, token);

              return nativeFetch(input, nextInit);
            });
          })
          .catch(function () {
            return response;
          });
      });
    };
  }

  function refreshOnActivation() {
    if (document.visibilityState && document.visibilityState !== "visible") {
      return;
    }
    // The token rendered with the page is already current; don't spend a
    // request on the initial pageshow/focus pair.
    if (Date.now() - pageLoadedAt < 2000) {
      return;
    }
    refreshToken(true);
  }

  document.addEventListener("visibilitychange", refreshOnActivation);
  window.addEventListener("focus", refreshOnActivation);
  window.addEventListener("pageshow", refreshOnActivation);
  window.setInterval(function () {
    if (document.visibilityState === "visible") {
      refreshToken(false);
    }
  }, 120000);

  window.CMSCsrf = {
    refresh: function () {
      return refreshToken(true);
    },
    applyToken: applyToken,
    registerHolder: function (holder) {
      if (typeof holder === "function") {
        holders.push(holder);
      }
    },
    isTokenError: isTokenError
  };
})();
