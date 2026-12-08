/* Example installable plugin frontend — registers a settings page while active. */
(function () {
  if (!window.MyMatePlugins || typeof window.MyMatePlugins.register !== 'function') {
    console.warn('[noop] MyMatePlugins host missing');
    return;
  }
  window.MyMatePlugins.register('noop', {
    settingsPages: [
      {
        id: 'self-test',
        label: 'No-op self-test',
        mount: function (el) {
          el.innerHTML =
            '<p style="color:rgba(255,255,255,0.55);font-size:12px;line-height:1.5">' +
            'This settings page is served from the <code>noop</code> plugin zip and only loads while the plugin is active.' +
            '</p>';
        },
      },
    ],
  });
})();
