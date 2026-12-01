/*
 * Scripts of the Info tab of Site Health. Plain JavaScript, no build step.
 *
 * "Copy site info to clipboard": the click is handled on the document so it keeps working after the CMS loads the
 * tab without a full page reload. <site-health-clock>: a custom element, so it works every time the CMS inserts the
 * tab, whether the script was loaded before or after it.
 */
(function () {
  'use strict';

  function copyWithFallback(text) {
    // For pages that are not a secure context (plain http), where the Clipboard API is not available
    var area = document.createElement('textarea');
    area.value = text;
    area.setAttribute('readonly', '');
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.appendChild(area);
    area.select();
    var copied = false;
    try {
      copied = document.execCommand('copy');
    } catch (e) {
      copied = false;
    }
    document.body.removeChild(area);

    return copied ? Promise.resolve() : Promise.reject(new Error('copy failed'));
  }

  function copy(text) {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text).catch(function () {
        return copyWithFallback(text);
      });
    }

    return copyWithFallback(text);
  }

  document.addEventListener('click', function (event) {
    var button = event.target.closest ? event.target.closest('[data-site-health-copy]') : null;
    if (!button) {
      return;
    }

    event.preventDefault();
    var source = document.getElementById(button.getAttribute('data-site-health-copy'));
    var message = button.parentNode.querySelector('.site-health__copied');
    if (!source) {
      return;
    }

    copy(source.value).then(function () {
      if (message) {
        message.hidden = false;
        window.setTimeout(function () {
          message.hidden = true;
        }, 3000);
      }
    }, function () {
      // Nothing could write to the clipboard: select the text so it can be copied by hand
      source.hidden = false;
      source.focus();
      source.select();
    });
  });

  function pad(number) {
    return (number < 10 ? '0' : '') + number;
  }

  function formatAmount(seconds) {
    var hours = Math.floor(seconds / 3600);
    var minutes = Math.floor((seconds % 3600) / 60);
    var rest = seconds % 60;

    if (hours > 0) {
      return hours + ' h ' + minutes + ' min';
    }

    return minutes > 0 ? minutes + ' min ' + rest + ' s' : rest + ' s';
  }

  function formatTime(date) {
    return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate()) + ' ' +
      pad(date.getHours()) + ':' + pad(date.getMinutes()) + ':' + pad(date.getSeconds());
  }

  function timezoneName() {
    try {
      return Intl.DateTimeFormat().resolvedOptions().timeZone || '';
    } catch (e) {
      return '';
    }
  }

  function line(className, text) {
    var element = document.createElement('p');
    element.className = className;
    // textContent, never innerHTML: the messages come from attributes
    element.textContent = text;

    return element;
  }

  /*
   * Compares the time of the server with the clock of this browser. Both are the number of seconds since 1970, so
   * the timezone of either does not matter. The page needs a moment to arrive, so a difference under a minute is
   * counted as the same time.
   */
  if (window.customElements && !window.customElements.get('site-health-clock')) {
    window.customElements.define('site-health-clock', class extends HTMLElement {
      connectedCallback() {
        var server = parseInt(this.getAttribute('data-server-time'), 10);
        if (!server) {
          return;
        }

        var now = new Date();
        var difference = Math.round(now.getTime() / 1000) - server;
        var inSync = Math.abs(difference) < 60;
        var message = inSync
          ? this.getAttribute('data-in-sync')
          : this.getAttribute(difference > 0 ? 'data-server-behind' : 'data-server-ahead')
            .replace('{amount}', formatAmount(Math.abs(difference)));

        this.setAttribute('data-state', inSync ? 'ok' : 'attention');
        this.textContent = '';
        this.appendChild(line('site-health__clock-title', this.getAttribute('data-title')));
        this.appendChild(line('site-health__clock-message', message));
        this.appendChild(line('site-health__clock-browser', this.getAttribute('data-browser')
          .replace('{time}', formatTime(now))
          .replace('{timezone}', timezoneName())));
        if (!inSync) {
          this.appendChild(line('site-health__clock-hint', this.getAttribute('data-hint')));
        }
      }
    });
  }
}());
