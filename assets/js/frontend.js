(function() {
  var checkedExpirationIds = {};
  var timerIntervalId = null;
  var hydrateDebounceId = null;
  var geoFetchSeq = 0;
  var activeGeoAbortController = null;

  function setAwpCookie(name, value, expires) {
    var secureAttr = window.location.protocol === 'https:' ? ';Secure' : '';
    document.cookie = name + '=' + value + ';' + expires + ';path=/;SameSite=Lax' + secureAttr;
  }

  function clearAwpCookie(name) {
    var secureAttr = window.location.protocol === 'https:' ? ';Secure' : '';
    document.cookie = name + '=; Max-Age=-99999999; path=/; SameSite=Lax' + secureAttr;
  }

  function getAwpCookie(name) {
    if (!document.cookie) return '';
    var prefix = name + '=';
    var parts = document.cookie.split(';');
    for (var i = 0; i < parts.length; i++) {
      var part = parts[i].trim();
      if (part.indexOf(prefix) === 0) {
        return part.substring(prefix.length);
      }
    }
    return '';
  }

  function roundHalfAwayFixed(num, decimals) {
    var n = parseFloat(num);
    if (!isFinite(n)) return (0).toFixed(decimals);
    var factor = Math.pow(10, decimals);
    var sign = n < 0 ? -1 : 1;
    var rounded = (sign * Math.round(Math.abs(n) * factor + 1e-11)) / factor;
    if (Math.abs(rounded) < 0.5 / factor) rounded = 0;
    return rounded.toFixed(decimals);
  }

  function fnv1a32(str) {
    var hash = 0x811c9dc5;
    for (var i = 0; i < str.length; i++) {
      hash ^= str.charCodeAt(i);
      hash = typeof Math.imul === 'function'
        ? Math.imul(hash, 0x01000193)
        : ((hash * 0x01000193) | 0);
    }
    return ('00000000' + (hash >>> 0).toString(16)).slice(-8);
  }

  function getDefaultRadius() {
    var el = document.querySelector('[data-default-radius]');
    if (el) {
      var parsed = parseFloat(el.getAttribute('data-default-radius'));
      if (isFinite(parsed) && parsed > 0) return parsed;
    }
    if (typeof awpposts_geo_config !== 'undefined' && awpposts_geo_config.defaultRadius) {
      var cfgRad = parseFloat(awpposts_geo_config.defaultRadius);
      if (isFinite(cfgRad) && cfgRad > 0) return cfgRad;
    }
    return 5;
  }

  function getUserGeoState() {
    var latStr = getAwpCookie('awpposts_user_lat');
    var lngStr = getAwpCookie('awpposts_user_lng');
    if (latStr === '' || lngStr === '') return null;

    var lat = parseFloat(latStr);
    var lng = parseFloat(lngStr);
    if (!isFinite(lat) || !isFinite(lng) || lat < -90 || lat > 90 || lng < -180 || lng > 180) {
      return null;
    }

    var radStr = getAwpCookie('awpposts_user_radius');
    var radius = (radStr !== '' && isFinite(parseFloat(radStr)) && parseFloat(radStr) > 0)
      ? parseFloat(radStr)
      : getDefaultRadius();
    radius = Math.max(0.1, Math.min(5000, radius));

    var rawUnit = getAwpCookie('awpposts_user_unit');
    var unit = rawUnit === 'miles' ? 'miles' : 'km';

    var rawAddr = getAwpCookie('awpposts_user_address');
    var address = '';
    if (rawAddr !== '') {
      try {
        address = decodeURIComponent(rawAddr);
      } catch (e) {
        address = rawAddr;
      }
    }

    var rawTarget = getAwpCookie('awpposts_target_grid');
    var targetGrid = '';
    if (rawTarget !== '') {
      try {
        targetGrid = decodeURIComponent(rawTarget).replace(/[^A-Za-z0-9_-]/g, '');
      } catch (e) {
        targetGrid = rawTarget.replace(/[^A-Za-z0-9_-]/g, '');
      }
    }

    return {
      lat: lat,
      lng: lng,
      radius: radius,
      unit: unit,
      address: address,
      targetGrid: targetGrid
    };
  }

  function computeClientGeoSig(geo) {
    if (!geo) return '';
    var canonical = roundHalfAwayFixed(geo.lat, 3) + '|' +
      roundHalfAwayFixed(geo.lng, 3) + '|' +
      roundHalfAwayFixed(geo.radius, 1) + '|' +
      (geo.unit === 'miles' ? 'miles' : 'km');
    return fnv1a32(canonical);
  }

  function updateLiveDistances(context) {
    var ctx = context || document;
    var nodes = ctx.querySelectorAll('.awpposts-live-distance');
    if (!nodes.length) return;

    var geo = getUserGeoState();

    nodes.forEach(function(el) {
      var fallback = el.getAttribute('data-fallback') || '';
      if (!geo) {
        el.textContent = fallback;
        return;
      }

      var propLat = parseFloat(el.getAttribute('data-lat'));
      var propLng = parseFloat(el.getAttribute('data-lng'));
      if (!isFinite(propLat) || !isFinite(propLng)) {
        el.textContent = fallback;
        return;
      }

      var unit = el.getAttribute('data-unit') === 'miles' ? 'miles' : 'km';
      var suffix = el.getAttribute('data-suffix') || '';
      var earthRadius = unit === 'miles' ? 3959 : 6371;

      var dLat = (propLat - geo.lat) * Math.PI / 180;
      var dLon = (propLng - geo.lng) * Math.PI / 180;
      var lat1 = geo.lat * Math.PI / 180;
      var lat2 = propLat * Math.PI / 180;

      var a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
              Math.cos(lat1) * Math.cos(lat2) *
              Math.sin(dLon / 2) * Math.sin(dLon / 2);
      a = Math.min(1.0, Math.max(0.0, a));

      var distance = earthRadius * (2 * Math.asin(Math.sqrt(a)));
      var formatted = parseFloat(roundHalfAwayFixed(distance, 1)).toString();
      var unitLabel = unit === 'miles' ? 'mi' : 'km';

      el.textContent = formatted + ' ' + unitLabel + suffix;
    });
  }

  function hydrateLocationControls(context) {
    var ctx = context || document;
    var geo = getUserGeoState();

    var widgets = ctx.querySelectorAll('.awpposts-widget-outer-container');
    widgets.forEach(function(container) {
      var defRadius = parseFloat(container.getAttribute('data-default-radius')) || 5;
      var activeRadius = geo ? geo.radius : defRadius;

      var blockBtns = container.querySelectorAll('.awpposts-location-widget-btn');
      blockBtns.forEach(function(btn) {
        var textEl = btn.querySelector('.awpposts-loc-btn-text');
        if (geo) {
          btn.classList.add('has-location');
          if (textEl && btn.getAttribute('data-active-label')) {
            textEl.textContent = btn.getAttribute('data-active-label');
          }
        } else {
          btn.classList.remove('has-location');
          if (textEl && btn.getAttribute('data-default-label')) {
            textEl.textContent = btn.getAttribute('data-default-label');
          }
        }
      });

      var inlineBtns = container.querySelectorAll('.awpposts-inline-loc-btn');
      inlineBtns.forEach(function(btn) {
        if (geo) {
          btn.classList.add('has-location');
        } else {
          btn.classList.remove('has-location');
        }
      });

      var addrInputs = container.querySelectorAll('.awpposts-addr-input');
      addrInputs.forEach(function(input) {
        if (document.activeElement !== input) {
          input.value = (geo && geo.address) ? geo.address : '';
        }
      });

      var clearBtns = container.querySelectorAll('.awpposts-clear-input-btn');
      clearBtns.forEach(function(clearBtn) {
        clearBtn.style.display = (geo && geo.address) ? '' : 'none';
      });

      var sliders = container.querySelectorAll('.awpposts-radius-slider');
      sliders.forEach(function(slider) {
        var minVal = parseFloat(slider.getAttribute('min'));
        var maxVal = parseFloat(slider.getAttribute('max'));
        var val = activeRadius;
        if (isFinite(minVal)) val = Math.max(minVal, val);
        if (isFinite(maxVal)) val = Math.min(maxVal, val);
        slider.value = val;

        var unit = slider.getAttribute('data-unit') || 'km';
        var wrap = slider.closest('.awpposts-radius-slider-wrap');
        if (wrap) {
          var disp = wrap.querySelector('[id^="awpposts-radius-display-"]');
          var dispPop = wrap.querySelector('[id^="awpposts-radius-display-pop-"]');
          var tooltip = wrap.querySelector('.awpposts-slider-tooltip');
          var numInput = wrap.querySelector('.awpposts-radius-number');
          if (disp) disp.textContent = val + ' ' + unit;
          if (dispPop) dispPop.textContent = val + ' ' + unit;
          if (tooltip) tooltip.textContent = val;
          if (numInput) numInput.value = val;
        }
      });

      var standaloneNumbers = container.querySelectorAll('.awpposts-radius-number');
      standaloneNumbers.forEach(function(numInput) {
        var minVal = parseFloat(numInput.getAttribute('min'));
        var maxVal = parseFloat(numInput.getAttribute('max'));
        var val = activeRadius;
        if (isFinite(minVal)) val = Math.max(minVal, val);
        if (isFinite(maxVal)) val = Math.min(maxVal, val);
        numInput.value = val;
      });
    });

    var shortcodeWrappers = ctx.querySelectorAll('.awpposts-location-filter-wrapper');
    shortcodeWrappers.forEach(function(wrapper) {
      var defRadius = parseFloat(wrapper.getAttribute('data-default-radius')) || 5;
      var activeRadius = geo ? geo.radius : defRadius;
      var btn = wrapper.querySelector('.awpposts-location-btn');
      var sliderWrap = wrapper.querySelector('.awpposts-shortcode-radius-wrap');
      var slider = wrapper.querySelector('#awpposts-radius-slider');
      var disp = wrapper.querySelector('#awpposts-radius-display');

      if (btn) {
        var txt = btn.querySelector('.awpposts-loc-btn-text');
        if (geo) {
          btn.classList.add('has-location');
          if (txt && btn.getAttribute('data-active-label')) {
            txt.textContent = btn.getAttribute('data-active-label');
          }
        } else {
          btn.classList.remove('has-location');
          if (txt && btn.getAttribute('data-default-label')) {
            txt.textContent = btn.getAttribute('data-default-label');
          }
        }
      }

      if (sliderWrap) {
        sliderWrap.style.display = geo ? '' : 'none';
      }

      if (slider) {
        var minVal = parseFloat(slider.getAttribute('min'));
        var maxVal = parseFloat(slider.getAttribute('max'));
        var val = activeRadius;
        if (isFinite(minVal)) val = Math.max(minVal, val);
        if (isFinite(maxVal)) val = Math.min(maxVal, val);
        slider.value = val;
        if (disp) disp.textContent = val + ' km';
      }
    });
  }

  function buildGeoUrl(geo) {
    var url = new URL(window.location.href);
    url.searchParams.delete('awpposts_lat');
    url.searchParams.delete('awpposts_lng');
    url.searchParams.delete('awpposts_radius');
    url.searchParams.delete('awpposts_unit');
    url.searchParams.delete('awpposts_target_grid');

    if (geo) {
      url.searchParams.set('awpposts_lat', roundHalfAwayFixed(geo.lat, 3));
      url.searchParams.set('awpposts_lng', roundHalfAwayFixed(geo.lng, 3));
      url.searchParams.set('awpposts_radius', roundHalfAwayFixed(geo.radius, 1));
      url.searchParams.set('awpposts_unit', geo.unit === 'miles' ? 'miles' : 'km');
      if (geo.targetGrid) {
        url.searchParams.set('awpposts_target_grid', geo.targetGrid);
      }
    }

    return url.toString();
  }

  function applySwappedGridHtml(targetGrids, htmlText, geo) {
    var doc = new DOMParser().parseFromString(htmlText, 'text/html');
    var fetchedGrids = Array.prototype.slice.call(doc.querySelectorAll('[data-awpposts-radius-grid="1"]'));

    targetGrids.forEach(function(grid, index) {
      var dataId = grid.getAttribute('data-id');
      var elemId = grid.getAttribute('id');
      var match = null;

      if (dataId) {
        match = doc.querySelector('[data-awpposts-radius-grid="1"][data-id="' + dataId + '"]');
      }
      if (!match && elemId) {
        match = doc.getElementById(elemId);
      }
      if (!match && fetchedGrids[index]) {
        match = fetchedGrids[index];
      }

      if (match) {
        var targetInner = grid.querySelector('.elementor-widget-container');
        var sourceInner = match.querySelector('.elementor-widget-container');
        if (targetInner && sourceInner) {
          targetInner.innerHTML = sourceInner.innerHTML;
        } else {
          grid.innerHTML = match.innerHTML;
        }

        var myGridId = grid.getAttribute('data-awpposts-grid-id') || '';
        var expectedSig = (geo && (!geo.targetGrid || (myGridId !== '' && geo.targetGrid === myGridId)))
          ? computeClientGeoSig(geo)
          : '';
        grid.setAttribute('data-awpposts-geo-sig', match.getAttribute('data-awpposts-geo-sig') || expectedSig);
      }

      grid.classList.remove('awpposts-grid-loading');
      updateLiveDistances(grid);
      resolveEventBadgeFallbacks(grid);

      if (typeof jQuery !== 'undefined') {
        var $grid = jQuery(grid);
        if (window.elementorFrontend && window.elementorFrontend.elementsHandler && typeof window.elementorFrontend.elementsHandler.runReadyTrigger === 'function') {
          window.elementorFrontend.elementsHandler.runReadyTrigger($grid);
        }
        jQuery(document).trigger('jet-engine/listing-grid/after-load-more', [$grid]);
        jQuery(document).trigger('awpposts/radius-grid-updated', [grid]);
      }
    });

    updateTimers();
    hydrateExpirations();
    startTimerLoopIfNeeded();
  }

  function refreshRadiusGrids(targetGridId) {
    var geo = getUserGeoState();
    hydrateLocationControls();
    updateLiveDistances();

    var allGrids = Array.prototype.slice.call(document.querySelectorAll('[data-awpposts-radius-grid="1"]'));
    if (!allGrids.length) {
      var nextUrl = buildGeoUrl(geo);
      if (nextUrl !== window.location.href) {
        window.location.assign(nextUrl);
      } else {
        window.location.reload();
      }
      return;
    }

    var targetGrids = allGrids;
    var cleanTargetId = targetGridId ? String(targetGridId).replace(/[^A-Za-z0-9_-]/g, '') : '';
    if (cleanTargetId !== '') {
      var scoped = allGrids.filter(function(g) {
        return g.getAttribute('id') === cleanTargetId || g.getAttribute('data-awpposts-grid-id') === cleanTargetId;
      });
      if (scoped.length > 0) {
        targetGrids = scoped;
      } else {
        return;
      }
    }

    var requestSeq = ++geoFetchSeq;
    if (activeGeoAbortController && typeof activeGeoAbortController.abort === 'function') {
      activeGeoAbortController.abort();
      activeGeoAbortController = null;
    }

    targetGrids.forEach(function(g) {
      g.classList.add('awpposts-grid-loading');
    });

    var fetchUrl = buildGeoUrl(geo);

    if (typeof window.fetch === 'function' && typeof window.DOMParser === 'function') {
      var fetchOptions = {
        method: 'GET',
        credentials: 'same-origin',
        cache: 'no-store'
      };
      if (typeof window.AbortController === 'function') {
        activeGeoAbortController = new window.AbortController();
        fetchOptions.signal = activeGeoAbortController.signal;
      }

      window.fetch(fetchUrl, fetchOptions)
        .then(function(res) {
          if (!res.ok) throw new Error('HTTP ' + res.status);
          return res.text();
        })
        .then(function(htmlText) {
          if (requestSeq !== geoFetchSeq) return;
          applySwappedGridHtml(targetGrids, htmlText, geo);
        })
        .catch(function(err) {
          if (err && err.name === 'AbortError') return;
          if (requestSeq !== geoFetchSeq) return;
          targetGrids.forEach(function(g) {
            g.classList.remove('awpposts-grid-loading');
          });
        });
    } else if (typeof jQuery !== 'undefined' && typeof window.DOMParser === 'function') {
      jQuery.ajax({
        url: fetchUrl,
        method: 'GET',
        cache: false
      }).done(function(htmlText) {
        if (requestSeq !== geoFetchSeq) return;
        applySwappedGridHtml(targetGrids, htmlText, geo);
      }).fail(function() {
        if (requestSeq !== geoFetchSeq) return;
        targetGrids.forEach(function(g) {
          g.classList.remove('awpposts-grid-loading');
        });
      });
    }
  }

  function syncCachedGridsOnLoad() {
    hydrateLocationControls();
    updateLiveDistances();

    var geo = getUserGeoState();
    var allGrids = Array.prototype.slice.call(document.querySelectorAll('[data-awpposts-radius-grid="1"]'));
    if (!allGrids.length) return;

    var needsSync = false;
    allGrids.forEach(function(grid) {
      var currentSig = grid.getAttribute('data-awpposts-geo-sig') || '';
      var myGridId = grid.getAttribute('data-awpposts-grid-id') || '';
      var expectedSig = (geo && (!geo.targetGrid || (myGridId !== '' && geo.targetGrid === myGridId)))
        ? computeClientGeoSig(geo)
        : '';
      if (currentSig !== expectedSig) {
        needsSync = true;
      }
    });

    if (needsSync) {
      refreshRadiusGrids(geo ? geo.targetGrid : '');
    }
  }

  window.awpPssGeo = {
    getCookie: getAwpCookie,
    setCookie: setAwpCookie,
    clearCookie: clearAwpCookie,
    getUserState: getUserGeoState,
    updateLiveDistances: updateLiveDistances,
    hydrateControls: hydrateLocationControls,
    refreshRadiusGrids: refreshRadiusGrids
  };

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
    syncCachedGridsOnLoad();
  }

  if (document.readyState === 'loading') {
    document.addEventListener("DOMContentLoaded", initTimers);
  } else {
    initTimers();
  }

  window.addEventListener('elementor/frontend/init', function() {
    if (window.elementorFrontend) {
      window.elementorFrontend.hooks.addAction('frontend/element_ready/widget', function($scope) {
        var ctx = $scope && $scope[0] ? $scope[0] : document;
        resolveEventBadgeFallbacks(ctx);
        hydrateLocationControls(ctx);
        updateLiveDistances(ctx);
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
      updateLiveDistances(context);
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
        updateLiveDistances();
        updateTimers();
        hydrateExpirations();
        startTimerLoopIfNeeded();
      }, 250);
    });
  }

  // Geolocation auto-locate logic
  if (typeof awpposts_geo_config !== 'undefined') {
    (function(config) {
      if (getAwpCookie('awpposts_user_lat') !== '') return; // Already located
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
            if (getAwpCookie("awpposts_user_radius") === "") {
              setAwpCookie("awpposts_user_radius", defaultRadius, expires);
            }

            setTimeout(function() {
              refreshRadiusGrids('');
            }, 50);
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
    if (window.awpPssGeo) {
      window.awpPssGeo.refreshRadiusGrids('');
    } else {
      window.location.reload();
    }
  });

  // Global toggle location button handler
  window.awpPssToggleLocation = function(button) {
    var $btn = $(button);
    if ($btn.hasClass("is-loading")) return;

    var hasLocation = window.awpPssGeo
      ? (window.awpPssGeo.getCookie("awpposts_user_lat") !== '')
      : (document.cookie.indexOf("awpposts_user_lat=") !== -1);
    
    if ( hasLocation ) {
      // Clear cookies and refresh without breaking host page caches
      clearCookieSafe("awpposts_user_lat");
      clearCookieSafe("awpposts_user_lng");
      clearCookieSafe("awpposts_user_radius");
      clearCookieSafe("awpposts_user_unit");
      clearCookieSafe("awpposts_user_address");
      clearCookieSafe("awpposts_target_grid");
      $btn.removeClass("has-location").removeClass("is-loading");
      if ($btn.data("default-label")) {
        $btn.find(".awpposts-loc-btn-text").text($btn.data("default-label"));
      }
      if (window.awpPssGeo) {
        window.awpPssGeo.refreshRadiusGrids('');
      } else {
        window.location.reload();
      }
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
        clearCookieSafe("awpposts_target_grid");

        $btn.removeClass("is-loading").addClass("has-location");
        if ($btn.data("active-label")) {
          $btn.find(".awpposts-loc-btn-text").text($btn.data("active-label"));
        }
        if (window.awpPssGeo) {
          window.awpPssGeo.refreshRadiusGrids('');
        } else {
          window.location.reload();
        }
      }, function() {
        alert("Unable to retrieve your location. Please check browser permissions.");
        $btn.removeClass("is-loading");
        $btn.find(".awpposts-loc-btn-text").text($btn.data("default-label"));
      });
    }
  };

  // Helper function to reload JetEngine listing grids or Elementor Pro loop grids cleanly across full-page caches
  function triggerRefreshForElement($el) {
    var ajaxRefresh = $el.data('ajax-refresh') === 'yes';
    var targetGridId = $el.data('target-grid') || '';
    if (ajaxRefresh && typeof window.JetEngine !== 'undefined' && window.JetEngine.widgetListingGrid) {
      var $target_grid = $();
      if (targetGridId) {
        $target_grid = $('#' + targetGridId).closest('.elementor-widget-jet-listing-grid');
        if (!$target_grid.length) {
          $target_grid = $('.elementor-widget-jet-listing-grid').filter(function() { return $(this).attr('id') === targetGridId; });
        }
      } else {
        $target_grid = $('.elementor-widget-jet-listing-grid');
      }

      if ($target_grid.length) {
        $target_grid.each(function() {
          window.JetEngine.widgetListingGrid($(this));
        });
        $(document).trigger('jet-engine/listing-grid/reload');
        $(document).trigger('jet-filter-content-rendered');
        if (typeof window.JetSmartFilters !== 'undefined') {
          if (window.JetSmartFilters.filterGroup) {
            window.JetSmartFilters.filterGroup.update();
          } else if (window.JetSmartFilters.update) {
            window.JetSmartFilters.update();
          }
        }
        if (window.awpPssGeo) {
          window.awpPssGeo.hydrateControls();
          window.awpPssGeo.updateLiveDistances();
        }
        return;
      }
    }

    if (window.awpPssGeo && typeof window.awpPssGeo.refreshRadiusGrids === 'function') {
      window.awpPssGeo.refreshRadiusGrids(targetGridId);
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
    if (window.awpPssGeo ? window.awpPssGeo.getCookie("awpposts_user_radius") === "" : document.cookie.indexOf("awpposts_user_radius=") === -1) {
      var defRad = $container.closest(".awpposts-widget-outer-container").data("default-radius") || "5";
      setCookieSafe("awpposts_user_radius", defRad, expires);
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

    var hasLocation = window.awpPssGeo
      ? (window.awpPssGeo.getCookie("awpposts_user_lat") !== '')
      : (document.cookie.indexOf("awpposts_user_lat=") !== -1);

    if ( hasLocation ) {
      clearCookieSafe("awpposts_user_lat");
      clearCookieSafe("awpposts_user_lng");
      clearCookieSafe("awpposts_user_radius");
      clearCookieSafe("awpposts_user_address");
      clearCookieSafe("awpposts_user_unit");
      clearCookieSafe("awpposts_target_grid");

      $btn.removeClass("has-location").removeClass("is-loading");
      if ($btn.data("default-label")) {
        $btn.find(".awpposts-loc-btn-text").text($btn.data("default-label"));
      }
      $('#awpposts-addr-input-' + uid).val("");
      $('#awpposts-clear-btn-' + uid).hide();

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
          if (window.awpPssGeo ? window.awpPssGeo.getCookie("awpposts_user_radius") === "" : document.cookie.indexOf("awpposts_user_radius=") === -1) {
            var defRad = $btn.closest(".awpposts-widget-outer-container").data("default-radius") || "5";
            setCookieSafe("awpposts_user_radius", defRad, expires);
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

