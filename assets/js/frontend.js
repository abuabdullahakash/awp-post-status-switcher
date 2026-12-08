(function() {
  var checkedExpirationIds = {};
  var timerIntervalId = null;
  var hydrateDebounceId = null;

  function setAwpCookie(name, value, expires) {
    var secureAttr = window.location.protocol === 'https:' ? ';Secure' : '';
    document.cookie = name + '=' + value + ';' + expires + ';path=/;SameSite=Lax' + secureAttr;
  }

  function clearAwpCookie(name) {
    var secureAttr = window.location.protocol === 'https:' ? ';Secure' : '';
    document.cookie = name + '=; Max-Age=-99999999; path=/; SameSite=Lax' + secureAttr;
  }

  function startTimerLoopIfNeeded() {
    if (timerIntervalId !== null) return;
    var hasTimers = document.querySelector('.awpposts-live-timer') !== null;
    var hasExpirations = typeof window.awpposts_realtime_expirations !== 'undefined' && Object.keys(window.awpposts_realtime_expirations).length > 0;
    if (hasTimers || hasExpirations) {
      timerIntervalId = setInterval(function() {
        updateTimers();
        evaluateHiddenExpirations();
      }, 1000);
    }
  }

  function updateTimers() {
    var timers = document.querySelectorAll('.awpposts-live-timer');
    if (timers.length === 0) return;

    var now = Math.floor(Date.now() / 1000); // Current timestamp in seconds

    timers.forEach(function(timer) {
      var targetTime = parseInt(timer.getAttribute('data-endtime'), 10);
      var format = timer.getAttribute('data-format');
      var expiredText = timer.getAttribute('data-expiredtext');
      
      // Store initial difference to prevent infinite load loops from cached already-expired pages
      if (!timer.hasAttribute('data-initial-diff')) {
          timer.setAttribute('data-initial-diff', (targetTime - now).toString());
      }

      var diff = targetTime - now;

      if (diff <= 0) {
        if (!timer.hasAttribute('data-expired-handled')) {
          timer.setAttribute('data-expired-handled', 'true');
          timer.textContent = expiredText;
          
          var action = timer.getAttribute('data-action') || 'none';
          var mode = timer.getAttribute('data-mode') || 'switcher';
          var target = timer.getAttribute('data-target') || '';
          var postId = timer.getAttribute('data-postid') || '';
          
          var initialDiff = parseInt(timer.getAttribute('data-initial-diff'), 10);
          
          if (initialDiff > 0 || !timer.hasAttribute('data-ajax-attempted')) {
              timer.setAttribute('data-ajax-attempted', 'true');
              
              if (mode === 'switcher' && target && postId && typeof jQuery !== 'undefined') {
                  var $timer = jQuery(timer);
                  var $item = $timer.closest('.jet-listing-grid__item');
                  if (!$item.length) {
                      $item = $timer.closest('.elementor-widget');
                  }
                  
                  // Instantly hide it if loaded from cache to provide immediate correct UX
                  if (initialDiff <= 0 && $item.length) {
                      $item.hide();
                  }

                  // Instant AJAX transition to ensure backend is updated if Cron hasn't run
                  jQuery.post(awpposts_frontend_ajax.ajax_url, {
                      action: 'awpposts_frontend_instant_transition',
                      security: awpposts_frontend_ajax.nonce,
                      post_id: postId,
                      target_val: target,
                      ast_token: typeof window.awpposts_realtime_expirations !== 'undefined' && typeof window.awpposts_realtime_expirations[postId] === 'object' ? window.awpposts_realtime_expirations[postId].token : ''
                  }, function(response) {
                      if (response.success && initialDiff > 0) {
                          if ($item.length) {
                              $item.fadeOut(600, function() {
                                  if (typeof window.JetSmartFilters !== 'undefined' && window.JetSmartFilters.filterGroup) {
                                      window.JetSmartFilters.filterGroup.update();
                                  } else {
                                      $item.remove();
                                  }
                              });
                          }
                      }
                  });
              } else if (mode === 'badge') {
                  if (action === 'hide') {
                      if (typeof jQuery !== 'undefined') {
                          var $timer = jQuery(timer);
                          var $item = $timer.closest('.jet-listing-grid__item');
                          if (!$item.length) {
                              $item = $timer.closest('.elementor-widget'); // fallback if not in grid
                          }
                          if ($item.length) {
                              if (initialDiff > 0) {
                                  $item.fadeOut(600, function() {
                                      $item.remove();
                                      // Refresh smart filters if present so pagination numbers update
                                      if (typeof window.JetSmartFilters !== 'undefined' && window.JetSmartFilters.filterGroup) {
                                          window.JetSmartFilters.filterGroup.update();
                                      }
                                  });
                              } else {
                                  // Instant hide on cached page load
                                  $item.hide();
                              }
                          }
                      } else {
                          var item = timer.closest('.jet-listing-grid__item') || timer.closest('.elementor-widget');
                          if (item) item.style.display = 'none';
                      }
                  }
              }
          }
        }
        return;
      }

      var days = Math.floor(diff / (24 * 3600));
      var hours = Math.floor((diff % (24 * 3600)) / 3600);
      var minutes = Math.floor((diff % 3600) / 60);
      var seconds = diff % 60;

      if (format === 'digital') {
        // e.g. 03:09:03 or 14:03:09:03 (if days > 0)
        var out = [];
        if (days > 0) out.push(days.toString().padStart(2, '0'));
        out.push(hours.toString().padStart(2, '0'));
        out.push(minutes.toString().padStart(2, '0'));
        out.push(seconds.toString().padStart(2, '0'));
        timer.textContent = out.join(':');
      } else {
        // text format: 1d 2h 3m 4s
        var out = [];
        if (days > 0) out.push(days + 'd');
        if (hours > 0 || days > 0) out.push(hours + 'h');
        if (minutes > 0 || hours > 0 || days > 0) out.push(minutes + 'm');
        out.push(seconds + 's');
        timer.textContent = out.join(' ');
      }
    });
  }

  function evaluateHiddenExpirations() {
    if (typeof window.awpposts_realtime_expirations === 'undefined') return;

    var now = Math.floor(Date.now() / 1000);
    var expirations = window.awpposts_realtime_expirations;

    Object.keys(expirations).forEach(function(postId) {
      var expData = expirations[postId];
      var targetTime = typeof expData === 'object' ? expData.time : expData;
      var type = typeof expData === 'object' ? expData.type : 'ast';
      var rule = typeof expData === 'object' ? expData.rule : null;
      
      if (targetTime > 0 && targetTime <= now) {
        var elements = document.querySelectorAll('.post-' + postId + ', .elementor-post-' + postId);
        
        elements.forEach(function(el) {
          if (el.hasAttribute('data-expired-handled')) return;
          el.setAttribute('data-expired-handled', 'true');
          
          if (type === 'ast') {
             // AST logic: usually fade out instantly
             if (typeof jQuery !== 'undefined') {
               jQuery(el).hide();
             } else {
               el.style.display = 'none';
             }
          } else if (type === 'event' && rule) {
             // Event Expiration Logic: Depending on rule
             if (rule.action_type === 'change_status' && (rule.target_action === 'trash' || rule.target_action === 'delete' || rule.target_action === 'draft')) {
                 if (typeof jQuery !== 'undefined') {
                   jQuery(el).hide();
                 } else {
                   el.style.display = 'none';
                 }
             } else if (rule.action_type === 'change_status' && (rule.target_action === 'switch_status' || rule.target_action === 'target_feature')) {
                 var newStatus = rule.target_state || rule.target_feature || '';
                 if (typeof jQuery !== 'undefined') {
                     var $el = jQuery(el);
                     $el.removeClass('awpposts-status-event_expiration_logic');
                     if (newStatus === 'open') {
                         $el.removeClass('awpposts-status-closed');
                     } else if (newStatus.length > 4 && newStatus.slice(-4) === '_off') {
                         $el.removeClass('awpposts-status-' + newStatus.slice(0, -4));
                     } else if (newStatus) {
                         $el.addClass('awpposts-status-' + newStatus);
                     }
                 }
             } else {
                 // show_badge: we just let the badge naturally stay or fade out if it was just for the event duration
                 if (typeof jQuery !== 'undefined') {
                     jQuery(el).removeClass('awpposts-status-event_expiration_logic');
                 }
             }
          }
        });
        
        // Individual Event Badges logic
        var badges = document.querySelectorAll('.awpposts-event-badge[data-postid="' + postId + '"]');
        badges.forEach(function(badge) {
          if (badge.hasAttribute('data-badge-handled')) return;
          badge.setAttribute('data-badge-handled', 'true');
          
          if (badge.classList.contains('awpposts-hide-active')) {
             badge.classList.remove('awpposts-hide-active');
             badge.style.display = '';
          }
          var afterText = badge.getAttribute('data-after-text');
          if (afterText) {
             badge.textContent = afterText;
          }
        });
      }
    });
  }

  function hydrateExpirations() {
    if (typeof jQuery === 'undefined' || typeof awpposts_frontend_ajax === 'undefined') return;
    if (typeof window.awpposts_realtime_expirations === 'undefined') {
      window.awpposts_realtime_expirations = {};
    }

    var newIds = [];
    var classRegex = /(?:^|\s)(?:post-|elementor-post-)(\d+)(?:\s|$)/;
    
    var elements = document.querySelectorAll('[class*="post-"]');
    elements.forEach(function(el) {
      if (typeof el.className !== 'string') return;
      var match = el.className.match(classRegex);
      if (match && match[1]) {
        var postId = parseInt(match[1], 10);
        if (postId > 0 && !checkedExpirationIds[postId] && typeof window.awpposts_realtime_expirations[postId] === 'undefined' && newIds.indexOf(postId) === -1) {
          checkedExpirationIds[postId] = true;
          newIds.push(postId);
        }
      }
    });

    if (newIds.length > 0) {
      for (var i = 0; i < newIds.length; i += 200) {
        (function(batch) {
          jQuery.post(awpposts_frontend_ajax.ajax_url, {
            action: 'awpposts_get_expirations',
            post_ids: batch
          }, function(response) {
            if (response && response.success && response.data) {
              var keys = Object.keys(response.data);
              keys.forEach(function(id) {
                window.awpposts_realtime_expirations[id] = response.data[id];
              });
              if (keys.length > 0) {
                evaluateHiddenExpirations();
                startTimerLoopIfNeeded();
              }
            }
          }).fail(function() {
            batch.forEach(function(id) {
              delete checkedExpirationIds[id];
            });
          });
        })(newIds.slice(i, i + 200));
      }
    }
  }

  function resolveEventBadgeFallbacks(context) {
    var ctx = context || document;
    var containers = ctx.querySelectorAll('.jet-listing-grid__item');
    if (!containers.length) {
       containers = ctx.querySelectorAll('.elementor-widget-wrap');
    }
    
    containers.forEach(function(container) {
       var single = container.querySelector('.awpposts-event-badge-single');
       var tax = container.querySelector('.awpposts-event-badge-taxonomy');
       var globals = container.querySelectorAll('.awpposts-event-badge-global');
       
       if (single) {
           if (tax) tax.style.display = 'none';
           if (globals.length) globals.forEach(function(g) { g.style.display = 'none'; });
       } else if (tax) {
           if (globals.length) globals.forEach(function(g) { g.style.display = 'none'; });
       }
    });
  }

  function initTimers() {
    if (typeof window.awpposts_realtime_expirations === 'object' && window.awpposts_realtime_expirations !== null) {
      Object.keys(window.awpposts_realtime_expirations).forEach(function(id) {
        checkedExpirationIds[id] = true;
      });
    }
    resolveEventBadgeFallbacks();
    updateTimers();
    evaluateHiddenExpirations();
    startTimerLoopIfNeeded();
  }

  if (document.readyState === 'loading') {
    document.addEventListener("DOMContentLoaded", initTimers);
  } else {
    initTimers();
  }

  window.addEventListener('elementor/frontend/init', function() {
    if (window.elementorFrontend) {
      window.elementorFrontend.hooks.addAction('frontend/element_ready/widget', function($scope) {
        resolveEventBadgeFallbacks($scope[0]);
        updateTimers();
        hydrateExpirations();
        startTimerLoopIfNeeded();
      });
    }
  });

  if (typeof jQuery !== 'undefined') {
    // JetEngine official hooks
    jQuery(document).on('jet-engine/listing-grid/after-load-more jet-filter-content-rendered', function(event, $scope) {
      var context = $scope ? $scope[0] : document;
      resolveEventBadgeFallbacks(context);
      updateTimers();
      hydrateExpirations();
      startTimerLoopIfNeeded();
    });

    // Universal fallback for Elementor Loop Grid AJAX pagination & others (debounced, skipping non-listing requests)
    jQuery(document).ajaxComplete(function(event, xhr, settings) {
      if (settings && settings.data && typeof settings.data === 'string') {
        if (
          settings.data.indexOf('action=awpposts_get_expirations') !== -1 ||
          settings.data.indexOf('action=awpposts_frontend_instant_transition') !== -1 ||
          settings.data.indexOf('action=awpposts_frontend_toggle') !== -1 ||
          settings.data.indexOf('action=heartbeat') !== -1
        ) {
          return;
        }
      }
      clearTimeout(hydrateDebounceId);
      hydrateDebounceId = setTimeout(function() {
        resolveEventBadgeFallbacks();
        updateTimers();
        hydrateExpirations();
        startTimerLoopIfNeeded();
      }, 250);
    });
  }

  // Geolocation auto-locate logic
  if (typeof awpposts_geo_config !== 'undefined') {
    (function(config) {
      if (document.cookie.indexOf("awpposts_user_lat=") !== -1) return; // Already located
      if (sessionStorage.getItem("awpposts_auto_locate_asked") === "yes") return; // Asked this session

      if (!navigator.geolocation) return;

      sessionStorage.setItem("awpposts_auto_locate_asked", "yes");

      navigator.geolocation.getCurrentPosition(
        function(position) {
          var d = new Date();
          d.setTime(d.getTime() + (24*60*60*1000));
          var expires = "expires=" + d.toUTCString();
          var lat = position.coords.latitude;
          var lng = position.coords.longitude;
          var provider = config.provider || 'osm';
          var googleKey = config.googleKey || '';
          var mapboxKey = config.mapboxKey || '';
          var defaultRadius = config.defaultRadius || 5;

          function saveAndReload(addr) {
            setAwpCookie("awpposts_user_address", encodeURIComponent(addr), expires);
            setAwpCookie("awpposts_user_lat", lat, expires);
            setAwpCookie("awpposts_user_lng", lng, expires);
            setAwpCookie("awpposts_user_unit", "km", expires);
            if (document.cookie.indexOf("awpposts_user_radius=") === -1) {
              setAwpCookie("awpposts_user_radius", defaultRadius, expires);
            }
            
            setTimeout(function() {
              window.location.reload();
            }, 100);
          }
          
          function fetchOSM() {
            var revUrl = "https://nominatim.openstreetmap.org/reverse?format=json&lat=" + lat + "&lon=" + lng;
            var xhr = new XMLHttpRequest();
            xhr.open('GET', revUrl, true);
            xhr.onload = function() {
              if (xhr.status >= 200 && xhr.status < 400) {
                var data = JSON.parse(xhr.responseText);
                saveAndReload((data && data.display_name) ? data.display_name : (config.defaultLocMsg || "Current Location"));
              } else saveAndReload((config.defaultLocMsg || "Current Location"));
            };
            xhr.onerror = function() { saveAndReload((config.defaultLocMsg || "Current Location")); };
            xhr.send();
          }

          if (provider === 'google' && googleKey) {
            var revUrl = "https://maps.googleapis.com/maps/api/geocode/json?latlng=" + lat + "," + lng + "&key=" + googleKey;
            var xhr = new XMLHttpRequest();
            xhr.open('GET', revUrl, true);
            xhr.onload = function() {
              if (xhr.status >= 200 && xhr.status < 400) {
                var data = JSON.parse(xhr.responseText);
                saveAndReload((data && data.results && data.results[0]) ? data.results[0].formatted_address : (config.defaultLocMsg || "Current Location"));
              } else fetchOSM();
            };
            xhr.onerror = function() { fetchOSM(); };
            xhr.send();
          } else if (provider === 'mapbox' && mapboxKey) {
            var revUrl = "https://api.mapbox.com/search/geocode/v6/reverse?longitude=" + lng + "&latitude=" + lat + "&access_token=" + mapboxKey;
            var xhr = new XMLHttpRequest();
            xhr.open('GET', revUrl, true);
            xhr.onload = function() {
              if (xhr.status >= 200 && xhr.status < 400) {
                var data = JSON.parse(xhr.responseText);
                saveAndReload((data && data.features && data.features[0]) ? (data.features[0].properties.full_address || data.features[0].properties.name) : (config.defaultLocMsg || "Current Location"));
              } else fetchOSM();
            };
            xhr.onerror = function() { fetchOSM(); };
            xhr.send();
          } else {
            fetchOSM();
          }
        },
        function(error) {
          // User denied or error occurred, do nothing but keep session recorded
        },
        { timeout: 10000, enableHighAccuracy: true }
      );
    })(typeof awpposts_geo_config !== 'undefined' ? awpposts_geo_config : {});
  }
})();

(function($) {
  function setCookieSafe(name, value, expires) {
    var secureAttr = window.location.protocol === 'https:' ? ';Secure' : '';
    document.cookie = name + '=' + value + ';' + expires + ';path=/;SameSite=Lax' + secureAttr;
  }

  function clearCookieSafe(name) {
    var secureAttr = window.location.protocol === 'https:' ? ';Secure' : '';
    document.cookie = name + '=; Max-Age=-99999999; path=/; SameSite=Lax' + secureAttr;
  }

  function appendSuggestionItem($results, lat, lng, displayName) {
    $('<div class="awpposts-addr-item"></div>')
      .attr('data-lat', lat)
      .attr('data-lng', lng)
      .text(displayName)
      .appendTo($results);
  }

  function appendNoSuggestionsItem($results, text) {
    $('<div class="awpposts-addr-item"></div>')
      .css({ cursor: 'default', color: '#94a3b8' })
      .text(text)
      .appendTo($results);
  }

  // Frontend status toggle button handler for [awpposts_toggle_button]
  window.awpPssFrontendToggle = function(button) {
    var $btn = $(button);
    if ($btn.hasClass('is-loading') || typeof awpposts_frontend_ajax === 'undefined') {
      return;
    }

    var postId = $btn.data('post-id');
    var featureKey = $btn.data('feature');
    var nonce = $btn.data('nonce');
    var labelOn = $btn.attr('data-label-on') || '';
    var labelOff = $btn.attr('data-label-off') || '';

    $btn.addClass('is-loading').prop('disabled', true);

    $.post(awpposts_frontend_ajax.ajax_url, {
      action: 'awpposts_frontend_toggle',
      post_id: postId,
      feature_key: featureKey,
      security: nonce
    }, function(response) {
      $btn.removeClass('is-loading').prop('disabled', false);
      if (response && response.success && response.data) {
        if (response.data.new_state) {
          $btn.addClass('is-active');
          if (labelOn) {
            $btn.find('.awpposts-btn-text').text(labelOn);
          }
        } else {
          $btn.removeClass('is-active');
          if (labelOff) {
            $btn.find('.awpposts-btn-text').text(labelOff);
          }
        }
      } else {
        var errMsg = (response && typeof response.data === 'string') ? response.data : 'Unable to update status.';
        window.awpPssShowToast(errMsg, true);
      }
    }).fail(function() {
      $btn.removeClass('is-loading').prop('disabled', false);
      window.awpPssShowToast('Server error occurred.', true);
    });
  };

  // Handle Slider Input & Change using delegation
  $(document).on('input', '#awpposts-radius-slider', function(e) {
    var display = document.getElementById('awpposts-radius-display');
    if (display) {
      display.textContent = e.target.value + ' km';
    }
  });

  $(document).on('change', '#awpposts-radius-slider', function(e) {
    var val = e.target.value;
    var d = new Date();
    d.setTime(d.getTime() + (24*60*60*1000));
    setCookieSafe("awpposts_user_radius", val, "expires=" + d.toUTCString());
    window.location.reload();
  });

  // Global toggle location button handler
  window.awpPssToggleLocation = function(button) {
    var $btn = $(button);
    if ($btn.hasClass("is-loading")) return;

    var hasLocation = (document.cookie.indexOf("awpposts_user_lat=") !== -1);
    
    if ( hasLocation ) {
      // Clear cookies and reload
      clearCookieSafe("awpposts_user_lat");
      clearCookieSafe("awpposts_user_lng");
      clearCookieSafe("awpposts_user_radius");
      clearCookieSafe("awpposts_user_unit");
      clearCookieSafe("awpposts_user_address");
      window.location.reload();
    } else {
      if (!navigator.geolocation) {
        alert("Geolocation is not supported by your browser");
        return;
      }
      
      $btn.addClass("is-loading");
      $btn.find(".awpposts-loc-btn-text").text("Locating...");

      navigator.geolocation.getCurrentPosition(function(position) {
        var d = new Date();
        d.setTime(d.getTime() + (24*60*60*1000)); // 1 day cookie
        var expires = "expires="+ d.toUTCString();
        setCookieSafe("awpposts_user_lat", position.coords.latitude, expires);
        setCookieSafe("awpposts_user_lng", position.coords.longitude, expires);
        setCookieSafe("awpposts_user_radius", "5", expires); // Default 5km initially
        setCookieSafe("awpposts_user_unit", "km", expires);
        
        window.location.reload();
      }, function() {
        alert("Unable to retrieve your location. Please check browser permissions.");
        $btn.removeClass("is-loading");
        $btn.find(".awpposts-loc-btn-text").text($btn.data("default-label"));
      });
    }
  };

  // Helper function to reload JetEngine listing grids or standard page
  function triggerRefreshForElement($el) {
    var ajaxRefresh = $el.data('ajax-refresh') === 'yes';
    var targetGridId = $el.data('target-grid');
    if (ajaxRefresh) {
      if (typeof window.JetEngine !== 'undefined' && window.JetEngine.widgetListingGrid) {
        if (targetGridId) {
          var $target_grid = $('#' + targetGridId).closest('.elementor-widget-jet-listing-grid');
          if (!$target_grid.length) {
            $target_grid = $('.elementor-widget-jet-listing-grid').filter(function() { return $(this).attr('id') === targetGridId; });
          }
          if ($target_grid.length) {
            window.JetEngine.widgetListingGrid($target_grid);
          } else {
            $('.elementor-widget-jet-listing-grid').each(function() {
              window.JetEngine.widgetListingGrid($(this));
            });
          }
        } else {
          $('.elementor-widget-jet-listing-grid').each(function() {
            window.JetEngine.widgetListingGrid($(this));
          });
        }
      }
      $(document).trigger('jet-engine/listing-grid/reload');
      $(document).trigger('jet-filter-content-rendered');
      if (typeof window.JetSmartFilters !== 'undefined') {
        if (window.JetSmartFilters.filterGroup) {
          window.JetSmartFilters.filterGroup.update();
        } else if(window.JetSmartFilters.update) {
          window.JetSmartFilters.update();
        }
      }
    } else {
      window.location.reload();
    }
  }

  // Handle Autocomplete input and fetching suggestions
  $(document).on("input", ".awpposts-addr-input", function() {
    var $input = $(this);
    var query = $input.val().trim();
    var $container = $input.closest(".awpposts-autocomplete-container");
    var $results = $container.find(".awpposts-addr-results");
    var $clearBtn = $container.find(".awpposts-clear-input-btn");
    
    var provider = $input.data("provider");
    var googleApiKey = $input.data("google-key");
    var mapboxApiKey = $input.data("mapbox-key");
    var noSuggestionsText = $input.data("err-no-suggestions") || "No location suggestions found";

    if ($input.val().length > 0) {
      $clearBtn.css("display", "flex");
    } else {
      $clearBtn.css("display", "none");
    }

    var searchTimeout = $input.data("search-timeout");
    clearTimeout(searchTimeout);

    if (query.length < 3) {
      $results.addClass("hidden").empty();
      return;
    }

    searchTimeout = setTimeout(function() {
      if ( provider === 'google' && googleApiKey ) {
        var searchUrl = "https://maps.googleapis.com/maps/api/geocode/json?address=" + encodeURIComponent(query) + "&key=" + googleApiKey;
        $.getJSON(searchUrl, function(data) {
          $results.empty().removeClass("hidden");
          if (data && data.results && data.results.length) {
            $.each(data.results, function(i, item) {
              var displayName = item.formatted_address;
              var lat = item.geometry.location.lat;
              var lng = item.geometry.location.lng;
              appendSuggestionItem($results, lat, lng, displayName);
            });
          } else {
            appendNoSuggestionsItem($results, noSuggestionsText);
          }
        }).fail(function() {
          fetchOSM();
        });
      } else if ( provider === 'mapbox' && mapboxApiKey ) {
        var searchUrl = "https://api.mapbox.com/search/geocode/v6/forward?q=" + encodeURIComponent(query) + "&access_token=" + mapboxApiKey + "&limit=5";
        $.getJSON(searchUrl, function(data) {
          $results.empty().removeClass("hidden");
          if (data && data.features && data.features.length) {
            $.each(data.features, function(i, item) {
              var displayName = item.properties.full_address || item.properties.name;
              var lng = item.geometry.coordinates[0];
              var lat = item.geometry.coordinates[1];
              appendSuggestionItem($results, lat, lng, displayName);
            });
          } else {
            appendNoSuggestionsItem($results, noSuggestionsText);
          }
        }).fail(function() {
          fetchOSM();
        });
      } else {
        fetchOSM();
      }

      function fetchOSM() {
        var searchUrl = "https://nominatim.openstreetmap.org/search?format=json&q=" + encodeURIComponent(query) + "&addressdetails=1&limit=5";
        $.getJSON(searchUrl, function(data) {
          $results.empty().removeClass("hidden");
          if (data && data.length) {
            $.each(data, function(i, item) {
              var displayName = item.display_name;
              appendSuggestionItem($results, item.lat, item.lon, displayName);
            });
          } else {
            appendNoSuggestionsItem($results, noSuggestionsText);
          }
        }).fail(function() {});
      }
    }, 350);

    $input.data("search-timeout", searchTimeout);
  });

  // Select autocomplete suggestion
  $(document).on("click", ".awpposts-addr-results .awpposts-addr-item[data-lat]", function() {
    var $item = $(this);
    var lat = $item.data("lat");
    var lng = $item.data("lng");
    var text = $item.text();
    var $container = $item.closest(".awpposts-autocomplete-container");
    var $input = $container.find(".awpposts-addr-input");
    var $results = $container.find(".awpposts-addr-results");
    
    var targetGridId = $input.data("target-grid");
    var scaleUnit = $input.data("scale-unit") || "km";

    var d = new Date();
    d.setTime(d.getTime() + (24*60*60*1000));
    var expires = "expires=" + d.toUTCString();

    setCookieSafe("awpposts_user_lat", lat, expires);
    setCookieSafe("awpposts_user_lng", lng, expires);
    setCookieSafe("awpposts_user_address", encodeURIComponent(text), expires);
    setCookieSafe("awpposts_user_unit", scaleUnit, expires);
    if (targetGridId) {
      setCookieSafe("awpposts_target_grid", encodeURIComponent(targetGridId), expires);
    } else {
      setCookieSafe("awpposts_target_grid", "", expires);
    }
    if (document.cookie.indexOf("awpposts_user_radius=") === -1) {
      setCookieSafe("awpposts_user_radius", "5", expires);
    }

    $input.val(text);
    $results.addClass("hidden").empty();
    triggerRefreshForElement($input);
  });

  // Close results when clicking outside
  $(document).on("click", function(e) {
    if (!$(e.target).closest(".awpposts-addr-input").length && !$(e.target).closest(".awpposts-addr-results").length) {
      $(".awpposts-addr-results").addClass("hidden");
    }
  });

  // Update slider displays
  function updateWidgetSliderUI($slider, val) {
    var $container = $slider.closest(".awpposts-radius-slider-wrap");
    var $display = $container.find("[id^=awpposts-radius-display-]");
    var $display_pop = $container.find("[id^=awpposts-radius-display-pop-]");
    var $tooltip = $container.find(".awpposts-slider-tooltip");
    var $number = $container.find(".awpposts-radius-number");
    var unit = $slider.data("unit") || "km";
    
    $display.text(val + " " + unit);
    if ($display_pop.length) {
      $display_pop.text(val + " " + unit);
    }
    $tooltip.text(val);
    $number.val(val);
    
    var min = parseFloat($slider.attr('min')) || 0;
    var max = parseFloat($slider.attr('max')) || 100;
    var percent = (val - min) / (max - min);
    var offset = percent * $slider.width();
    $tooltip.css('left', offset + 'px');
  }

  // Initialize sliders on ready
  $(function() {
    $(".awpposts-radius-slider").each(function() {
      updateWidgetSliderUI($(this), $(this).val());
    });
  });

  $(document).on("input", ".awpposts-radius-slider", function() {
    updateWidgetSliderUI($(this), $(this).val());
  });

  $(document).on("input", ".awpposts-radius-number", function() {
    var $number = $(this);
    var val = parseFloat($number.val());
    var $container = $number.closest(".awpposts-radius-slider-wrap");
    var $slider = $container.find(".awpposts-radius-slider");
    var min = parseFloat($slider.attr('min'));
    var max = parseFloat($slider.attr('max'));
    if(val >= min && val <= max) {
      $slider.val(val);
      updateWidgetSliderUI($slider, val);
    }
  });

  function saveAndRefreshRadius(val) {
    var d = new Date();
    d.setTime(d.getTime() + (24*60*60*1000));
    setCookieSafe("awpposts_user_radius", val, "expires=" + d.toUTCString());
  }

  $(document).on("change", ".awpposts-radius-slider", function() {
    var $slider = $(this);
    saveAndRefreshRadius($slider.val());
    triggerRefreshForElement($slider);
  });

  $(document).on("change", ".awpposts-radius-number", function() {
    var $number = $(this);
    var val = parseFloat($number.val());
    var $container = $number.closest(".awpposts-radius-slider-wrap");
    var $slider = $container.find(".awpposts-radius-slider");
    var min = parseFloat($slider.attr('min'));
    var max = parseFloat($slider.attr('max'));
    if (isNaN(val) || val < min) val = min;
    if (val > max) val = max;
    $number.val(val);
    $slider.val(val);
    updateWidgetSliderUI($slider, val);
    saveAndRefreshRadius(val);
    triggerRefreshForElement($slider);
  });

  // Global Toast function
  window.awpPssShowToast = function(msg, isError) {
    var toast = $('<div></div>')
      .addClass('awpposts-toast' + (isError ? ' awpposts-toast-error' : ''))
      .text(msg);
    $("body").append(toast);
    setTimeout(function() {
      toast.addClass("show");
    }, 10);
    setTimeout(function() {
      toast.removeClass("show");
      setTimeout(function() { toast.remove(); }, 300);
    }, 4000);
  };

  // Popover Toggle
  window.awpPssToggleRadiusPopover = function(uid) {
    var $popover = $("#awpposts-radius-popover-content-" + uid);
    $popover.toggleClass("hidden");
    
    if (!$popover.hasClass("hidden") && !$popover.data("bound-click")) {
      $popover.data("bound-click", true);
      $(document).on("click.awpPssPopover", function(e) {
        var $trigger = $("#awpposts-radius-trigger-" + uid);
        if (!$(e.target).closest($popover).length && !$(e.target).closest($trigger).length) {
          $popover.addClass("hidden");
          $(document).off("click.awpPssPopover");
          $popover.data("bound-click", false);
        }
      });
    }
  };

  // Clear Location Field
  window.awpPssClearLocationField = function(uid) {
    clearCookieSafe("awpposts_user_lat");
    clearCookieSafe("awpposts_user_lng");
    clearCookieSafe("awpposts_user_radius");
    clearCookieSafe("awpposts_user_address");
    clearCookieSafe("awpposts_user_unit");
    clearCookieSafe("awpposts_target_grid");
    
    $('#awpposts-addr-input-' + uid).val("");
    $('#awpposts-clear-btn-' + uid).hide();
    
    var $el = $('#awpposts-addr-input-' + uid);
    triggerRefreshForElement($el);
  };

  // Widget geolocation locate button toggle
  window.awpPssWidgetToggleLocation = function(button, uid) {
    var $btn = $(button);
    if ($btn.hasClass("is-loading")) return;

    var ajaxRefresh = $btn.data('ajax-refresh') === 'yes';
    var targetGridId = $btn.data('target-grid');
    var scaleUnit = $btn.data('scale-unit') || 'km';

    var hasLocation = (document.cookie.indexOf("awpposts_user_lat=") !== -1);

    if ( hasLocation ) {
      clearCookieSafe("awpposts_user_lat");
      clearCookieSafe("awpposts_user_lng");
      clearCookieSafe("awpposts_user_radius");
      clearCookieSafe("awpposts_user_address");
      clearCookieSafe("awpposts_user_unit");
      clearCookieSafe("awpposts_target_grid");
      
      $btn.removeClass("has-location").removeClass("is-loading");
      $btn.find(".awpposts-loc-btn-text").text($btn.data("default-label"));
      
      triggerRefreshForElement($btn);
    } else {
      if (!navigator.geolocation) {
        window.awpPssShowToast("Geolocation is not supported by your browser", true);
        return;
      }

      $btn.addClass("is-loading");
      var loadingText = $btn.data("loading-label") || "Locating...";
      $btn.find(".awpposts-loc-btn-text").text(loadingText);

      navigator.geolocation.getCurrentPosition(function(position) {
        var d = new Date();
        d.setTime(d.getTime() + (24*60*60*1000));
        var expires = "expires=" + d.toUTCString();
        var googleApiKey = $btn.data("google-key");
        var mapboxApiKey = $btn.data("mapbox-key");
        var provider = $btn.data("provider");

        function handleGeoResult(addr) {
          setCookieSafe("awpposts_user_address", encodeURIComponent(addr), expires);
          setCookieSafe("awpposts_user_lat", position.coords.latitude, expires);
          setCookieSafe("awpposts_user_lng", position.coords.longitude, expires);
          setCookieSafe("awpposts_user_unit", scaleUnit, expires);
          if (targetGridId) {
            setCookieSafe("awpposts_target_grid", encodeURIComponent(targetGridId), expires);
          } else {
            setCookieSafe("awpposts_target_grid", "", expires);
          }
          if (document.cookie.indexOf("awpposts_user_radius=") === -1) {
            setCookieSafe("awpposts_user_radius", "5", expires);
          }
          
          $btn.removeClass("is-loading").addClass("has-location");
          $btn.find(".awpposts-loc-btn-text").text($btn.data("active-label"));
          
          triggerRefreshForElement($btn);
        }

        function fetchReverseOSM() {
          var revUrl = "https://nominatim.openstreetmap.org/reverse?format=json&lat=" + position.coords.latitude + "&lon=" + position.coords.longitude;
          $.getJSON(revUrl, function(data) {
            var defaultMsg = typeof awpposts_geo_config !== 'undefined' && awpposts_geo_config.defaultLocMsg ? awpposts_geo_config.defaultLocMsg : "Current Location";
            var addr = (data && data.display_name) ? data.display_name : defaultMsg;
            handleGeoResult(addr);
          }).fail(function() { 
            var defaultMsg = typeof awpposts_geo_config !== 'undefined' && awpposts_geo_config.defaultLocMsg ? awpposts_geo_config.defaultLocMsg : "Current Location";
            handleGeoResult(defaultMsg); 
          });
        }

        if (provider === 'google' && googleApiKey) {
          var revUrl = "https://maps.googleapis.com/maps/api/geocode/json?latlng=" + position.coords.latitude + "," + position.coords.longitude + "&key=" + googleApiKey;
          $.getJSON(revUrl, function(data) {
            var defaultMsg = typeof awpposts_geo_config !== 'undefined' && awpposts_geo_config.defaultLocMsg ? awpposts_geo_config.defaultLocMsg : "Current Location";
            var addr = (data && data.results && data.results[0]) ? data.results[0].formatted_address : defaultMsg;
            handleGeoResult(addr);
          }).fail(function() { fetchReverseOSM(); });
        } else if (provider === 'mapbox' && mapboxApiKey) {
          var revUrl = "https://api.mapbox.com/search/geocode/v6/reverse?longitude=" + position.coords.longitude + "&latitude=" + position.coords.latitude + "&access_token=" + mapboxApiKey;
          $.getJSON(revUrl, function(data) {
            var defaultMsg = typeof awpposts_geo_config !== 'undefined' && awpposts_geo_config.defaultLocMsg ? awpposts_geo_config.defaultLocMsg : "Current Location";
            var addr = (data && data.features && data.features[0]) ? (data.features[0].properties.full_address || data.features[0].properties.name) : defaultMsg;
            handleGeoResult(addr);
          }).fail(function() { fetchReverseOSM(); });
        } else {
          fetchReverseOSM();
        }
      }, function(error) {
        var msg = $btn.data("err-unavail") || "Unable to retrieve your location. Please check browser permissions.";
        if (error.code === error.PERMISSION_DENIED) {
          msg = $btn.data("err-denied") || "Location permission denied. Please allow location access in your browser settings.";
        } else if (error.code === error.TIMEOUT) {
          msg = "Location request timed out. Please try again or enter location manually.";
        }
        window.awpPssShowToast(msg, true);
        $btn.removeClass("is-loading");
        $btn.find(".awpposts-loc-btn-text").text($btn.data("default-label"));
      }, { timeout: 10000, enableHighAccuracy: true });
    }
  };

})(jQuery);

