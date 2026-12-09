/**
 * Calix SMx plugin frontend — settings page + device panel.
 * Loaded by MyMate only while the plugin is active.
 */
(function () {
  if (!window.MyMatePlugins || typeof window.MyMatePlugins.register !== 'function') {
    console.warn('[calix-smx] MyMatePlugins host missing');
    return;
  }

  var CSRF = function () {
    var m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
    return m ? decodeURIComponent(m[1]) : '';
  };

  var api = function (method, path, body) {
    var opts = {
      method: method,
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-XSRF-TOKEN': CSRF(),
      },
    };
    if (body !== undefined) {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(body);
    }
    return fetch('/api' + path, opts).then(function (res) {
      return res.json().then(function (json) {
        return { ok: res.ok, status: res.status, json: json };
      });
    });
  };

  function mountSettings(el) {
    el.className = 'calix-smx-settings';
    el.innerHTML =
      '<p style="margin:0 0 12px;color:rgba(255,255,255,0.4);font-size:12px">HTTPS northbound API. Connection test uses GET /rest/v1/config/version. Require verified TLS is on by default; turn it off only for lab SMx with a weak or self-signed cert.</p>' +
      '<label><span class="lbl">SMx base URL</span><input data-k="base_url" type="url" placeholder="https://smx.example.com:18443" autocomplete="off" /></label>' +
      '<label><span class="lbl">Username</span><input data-k="username" type="text" autocomplete="off" /></label>' +
      '<label><span class="lbl">Password</span><input data-k="password" type="password" autocomplete="off" /></label>' +
      '<label class="toggle"><input data-k="require_tls" type="checkbox" checked /><span class="lbl">Require verified TLS</span></label>' +
      '<p class="help">When off, this plugin skips certificate verification for SMx calls only. MyMate’s own HTTPS and other plugins are unchanged.</p>' +
      '<div class="row">' +
      '<button type="button" data-act="test">Test connection</button>' +
      '<button type="button" class="primary" data-act="save">Save settings</button>' +
      '</div>' +
      '<p class="msg" data-msg></p>';

    var msg = el.querySelector('[data-msg]');
    var input = function (k) { return el.querySelector('[data-k="' + k + '"]'); };

    function setMsg(text, cls) {
      msg.textContent = text || '';
      msg.className = 'msg' + (cls ? ' ' + cls : '');
    }

    api('GET', '/plugins/calix-smx/settings').then(function (r) {
      if (!r.ok) {
        setMsg((r.json && r.json.message) || 'Could not load settings', 'err');
        return;
      }
      var v = (r.json.data && r.json.data.values) || {};
      input('base_url').value = v.base_url || '';
      input('username').placeholder = v.username_set ? 'Leave blank to keep' : '';
      input('password').placeholder = v.password_set ? 'Leave blank to keep' : '';
      input('require_tls').checked = v.require_tls !== false;
      if (v.configured) setMsg('Configured — test_path ' + (v.test_path || '/rest/v1/config/version'));
    });

    el.querySelector('[data-act="save"]').addEventListener('click', function () {
      var settings = {
        base_url: input('base_url').value,
        require_tls: input('require_tls').checked,
      };
      if (input('username').value !== '') settings.username = input('username').value;
      if (input('password').value !== '') settings.password = input('password').value;
      setMsg('Saving…');
      api('PUT', '/plugins/calix-smx/settings', { settings: settings }).then(function (r) {
        if (!r.ok) {
          setMsg((r.json && r.json.message) || 'Save failed', 'err');
          return;
        }
        var v = (r.json.data && r.json.data.values) || {};
        input('username').value = '';
        input('password').value = '';
        input('username').placeholder = 'Leave blank to keep';
        input('password').placeholder = 'Leave blank to keep';
        input('require_tls').checked = v.require_tls !== false;
        setMsg('Saved', 'ok');
      });
    });

    el.querySelector('[data-act="test"]').addEventListener('click', function () {
      setMsg('Testing…');
      api('POST', '/plugins/calix-smx/settings/test').then(function (r) {
        if (r.json && r.json.ok) setMsg('Connection ok', 'ok');
        else setMsg((r.json && r.json.error) || 'Connection failed', 'err');
      });
    });
  }

  function mountDevicePanel(el, ctx) {
    el.className = 'calix-smx-panel';
    var d = ctx.device || {};
    var meta = d.smx || d.plugin_smx || null;
    // Until inventory attaches smx metadata, show a lightweight connection hint for ping-only devices
    // that operators associate with SMx (plugin still owns this surface).
    if (!meta) {
      el.innerHTML =
        '<p style="color:rgba(255,255,255,0.4);margin:0">No SMx inventory link on this device yet. After inventory sync, OLT/ONT identity appears here.</p>';
      return;
    }
    var status = meta.alarm_status || 'clear';
    var statusLabel = meta.highest_severity || status.toUpperCase();
    var alarms = Array.isArray(meta.alarms) ? meta.alarms : [];
    var alarmRows = alarms
      .slice(0, 8)
      .map(function (a) {
        return (
          '<li class="sev-' + escapeHtml(String(a.severity || '').toLowerCase()) + '">' +
          '<span class="sev">' + escapeHtml(a.severity || '—') + '</span> ' +
          escapeHtml(a.description || a.condition || 'Standing alarm') +
          '</li>'
        );
      })
      .join('');
    el.innerHTML =
      '<dl>' +
      '<div class="kv"><dt>Kind</dt><dd>' + escapeHtml(meta.kind || '—') + '</dd></div>' +
      '<div class="kv"><dt>External id</dt><dd>' + escapeHtml(meta.external_id || '—') + '</dd></div>' +
      '<div class="kv"><dt>Parent</dt><dd>' + escapeHtml(meta.parent_external_id || '—') + '</dd></div>' +
      '<div class="kv"><dt>Alarm status</dt><dd class="sev-' + escapeHtml(String(status).toLowerCase()) + '">' +
      escapeHtml(statusLabel) +
      (meta.alarm_count ? ' (' + escapeHtml(String(meta.alarm_count)) + ')' : '') +
      '</dd></div>' +
      '</dl>' +
      (alarmRows
        ? '<p class="alarms-h">Standing alarms</p><ul class="alarms">' + alarmRows + '</ul>'
        : '<p class="alarms-empty">No standing alarms</p>');
  }

  function escapeHtml(s) {
    return String(s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  window.MyMatePlugins.register('calix-smx', {
    settingsPages: [
      {
        id: 'connection',
        label: 'Calix SMx',
        mount: mountSettings,
      },
    ],
    devicePanels: [
      {
        id: 'smx-identity',
        label: 'Calix SMx',
        match: function (device) {
          return !!(device && (device.smx || device.plugin_smx));
        },
        mount: mountDevicePanel,
      },
    ],
  });
})();
