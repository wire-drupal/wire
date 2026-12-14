if (window.wire === undefined) {
  window.wire = new Wire();
  window.Wire = window.wire;
}

if (window.Alpine) {
  document.addEventListener("DOMContentLoaded", function () {
    setTimeout(function () {
      console.warn("Wire: It looks like AlpineJS has already been loaded. Make sure Wire\'s scripts are loaded before Alpine.\\n\\n Reference docs for more info: https://wire.cornel.co/docs/alpine-js")
    })
  });
}

window.deferLoadingAlpine = function (callback) {
  window.addEventListener('wire:load', function () {
    callback();
  });
};

(function () {
  var started = false;

  function startWire() {
    if (!started) {
      started = true;
      window.wire.start();
    }
  }

  window.addEventListener('alpine:initializing', startWire);

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', startWire);
  }
  else {
    // This script came with markup that Drupal AJAX inserted.
    startWire();
  }

  // Stop the components whose markup has left the document.
  function removeDetachedComponents() {
    var store = window.wire.components;
    store.components().forEach(function (component) {
      if (!document.documentElement.contains(component.el)) {
        store.removeComponent(component);
      }
    });
  }

  // Start components that Drupal AJAX inserts, and stop the ones it removes.
  // Drupal detaches before it removes the markup, and a client-side dialog
  // keeps its markup on close. So check the document after the detach.
  function registerBehavior() {
    // Without drupal.js, Wire starts but does not follow Drupal AJAX.
    if (!window.Drupal || !window.Drupal.behaviors) {
      return false;
    }
    window.Drupal.behaviors.wire = {
      attach: function () {
        if (started) {
          removeDetachedComponents();
          window.wire.rescan();
        }
      },
      detach: function (context, settings, trigger) {
        if (trigger === 'unload') {
          setTimeout(removeDetachedComponents, 0);
        }
      }
    };
    return true;
  }

  // A deferred drupal.js runs after this script, but before DOMContentLoaded.
  if (!registerBehavior() && document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', registerBehavior);
  }
})();
