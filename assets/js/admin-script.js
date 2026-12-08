jQuery(document).ready(function ($) {
  
  // State to track if we need a reload when modal closes
  var awpposts_needs_reload = false;
  var awpposts_current_post_id = null;
  var awpposts_current_nonce = null;

  // Open Modal and Load Features
  $(document).on("click", ".awpposts-open-modal-btn", function (e) {
    e.preventDefault();
    awpposts_needs_reload = false;
    var $btn = $(this);
    var post_id = $btn.data("post-id");
    var nonce = $btn.data("nonce");
    
    awpposts_current_post_id = post_id;
    awpposts_current_nonce = nonce;

    var $modal = $("#awpposts-features-modal");
    var $content = $("#awpposts-modal-content");

    // Show modal and reset content to loading
    $modal.fadeIn(200);
    $content.html(
      '<div class="awpposts-modal-loading"><span class="spinner is-active"></span><p>Loading features...</p></div>'
    );

    // Fetch features for this post
    $.ajax({
      url: awpposts_ajax.ajax_url,
      type: "POST",
      dataType: "json",
      data: {
        action: "awpposts_get_features_modal",
        post_id: post_id,
        security: nonce,
      },
      success: function (response) {
        if (response.success && response.data.html) {
          $content.html(response.data.html);
        } else {
          var errMsg = (response && typeof response.data === 'string') ? response.data : 'Failed to load features.';
          $content.empty().append($('<div class="awpposts-modal-error"></div>').append($('<p></p>').text(errMsg)));
        }
      },
      error: function () {
        $content.html('<div class="awpposts-modal-error"><p>Server error occurred.</p></div>');
      },
    });
  });

  // Close Modal
  $(document).on("click", ".awpposts-modal-close, .awpposts-modal-overlay", function (e) {
    if ($(e.target).closest(".awpposts-modal-container").length === 0 || $(e.target).closest(".awpposts-modal-close").length > 0) {
      $("#awpposts-features-modal").fadeOut(200, function() {
        if (awpposts_needs_reload && awpposts_current_post_id && awpposts_current_nonce) {
          var $wrapper = $(".awpposts-open-modal-btn[data-post-id='" + awpposts_current_post_id + "']").closest(".awpposts-column-wrapper");
          if ($wrapper.length) {
            $wrapper.css("opacity", "0.5");
            $.ajax({
              url: awpposts_ajax.ajax_url,
              type: "POST",
              dataType: "json",
              data: {
                action: "awpposts_get_features_column",
                post_id: awpposts_current_post_id,
                security: awpposts_current_nonce
              },
              success: function(response) {
                if (response.success && response.data.html) {
                  $wrapper.replaceWith(response.data.html);
                } else {
                  location.reload();
                }
              },
              error: function() {
                location.reload();
              }
            });
          } else {
            location.reload();
          }
        }
      });
    }
  });

  // Notification Helper function to replace standard browser popup hooks
  function showNotification(msg, isError) {
    var bgColor = isError ? '#dc3232' : '#46b450';
    var $notice = $('<div class="awpposts-notice" style="position:fixed; top:40px; right:20px; padding:15px; background:' + bgColor + '; color:#fff; z-index:999999; border-radius:4px; box-shadow:0 1px 3px rgba(0,0,0,0.2); font-weight:500;"></div>').text(msg);
    $('body').append($notice);
    setTimeout(function() { 
      $notice.fadeOut(300, function() { $(this).remove(); }); 
    }, 4000);
  }

  // Handle Feature Toggle inside Modal
  $(document).on("click", ".awpposts-toggle-switch", function (e) {
    e.preventDefault();

    var $btn = $(this);
    if ($btn.hasClass("is-updating")) return;

    var feature_key = $btn.data("feature");
    var post_id = $btn.data("post-id");
    var nonce = $btn.data("nonce");

    $btn.addClass("is-updating");

    $.ajax({
      url: awpposts_ajax.ajax_url,
      type: "POST",
      dataType: "json",
      data: {
        action: "awpposts_toggle_feature",
        post_id: post_id,
        feature_key: feature_key,
        security: nonce,
      },
      success: function (response) {
        $btn.removeClass("is-updating");
        if (response.success) {
          awpposts_needs_reload = true;
          if (response.data.new_state) {
            $btn.addClass("is-active");
          } else {
            $btn.removeClass("is-active");
          }

          // Dynamically update the text if it's setup
          var $label = $("#awpposts-label-" + feature_key);
          if ($label.length && $label.attr("data-label-on") && $label.attr("data-label-off")) {
             var onText = $label.attr("data-label-on");
             var offText = $label.attr("data-label-off");
             $label.text(response.data.new_state ? onText : offText);
          }

        } else {
          showNotification(response.data || "Failed to toggle feature.", true);
        }
      },
      error: function () {
        $btn.removeClass("is-updating");
        showNotification("Server error occurred while updating.", true);
      },
    });
  });

  // Handle AST Save
  $(document).on("click", ".awpposts-ast-save-btn", function (e) {
    e.preventDefault();
    var $btn = $(this);
    var post_id = $btn.data("post-id");
    var nonce = $btn.data("nonce");
    var $container = $btn.closest(".awpposts-ast-settings");
    var time_val = $container.find(".awpposts-ast-time-input").val();
    var mode_val = $container.find(".awpposts-ast-mode-input").val();
    var target_val = $container.find(".awpposts-ast-target-input").val();
    var action_val = $container.find(".awpposts-ast-action-input").val();

    // Validation: Prevent silent deletion if one is filled but not the other
    if ( mode_val === 'switcher' && ((time_val && !target_val) || (!time_val && target_val)) ) {
        showNotification("Please provide both Time and Target State to set the timer.", true);
        return;
    }

    var originalText = $btn.text();
    $btn.text("Saving...").prop("disabled", true);
    var $feedback = $container.find(".awpposts-ast-save-feedback");
    $feedback.hide();
    
    // Send WP Site Timezone datetime-local string directly so PHP parses it in wp_timezone() without browser timezone drift
    $.post(awpposts_ajax.ajax_url, {
      action: "awpposts_save_auto_state_transition",
      post_id: post_id,
      security: nonce,
      ast_time: time_val,
      ast_mode: mode_val,
      ast_target: target_val,
      ast_action: action_val
    }, function(response) {
        $btn.text(originalText).prop("disabled", false);
        if (response.success) {
          awpposts_needs_reload = true;
          $feedback.fadeIn().delay(2000).fadeOut();
        } else {
          showNotification(response.data || "Failed to save.", true);
        }
    }).fail(function() {
        $btn.text(originalText).prop("disabled", false);
        showNotification("Server error.", true);
    });

  });

  // Handle AST badge click to open modal
  $(document).on("click", ".awpposts-badge-auto_state_transition", function (e) {
    e.preventDefault();
    e.stopPropagation();
    awpposts_needs_reload = false;
    
    var $btn = $(this);
    var post_id = $btn.data("post-id");
    var nonce = $btn.closest(".awpposts-column-wrapper").find(".awpposts-open-modal-btn").data("nonce");

    awpposts_current_post_id = post_id;
    awpposts_current_nonce = nonce;

    var $modal = $("#awpposts-features-modal");
    var $content = $("#awpposts-modal-content");

    $content.html('<div style="padding:40px; text-align:center;"><span class="spinner is-active"></span><p style="margin-top:20px;">Loading timer options...</p></div>');
    $modal.fadeIn(200);

    $.ajax({
      url: awpposts_ajax.ajax_url,
      type: "POST",
      dataType: "json",
      data: {
        action: "awpposts_get_ast_modal",
        post_id: post_id,
        security: nonce,
      },
      success: function (response) {
        if (response.success && response.data.html) {
          $content.html(response.data.html);
          
          var $timeInput = $content.find(".awpposts-ast-time-input");
          var savedTimestamp = $timeInput.attr("data-saved-timestamp");
          if (savedTimestamp) {
              if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/.test(savedTimestamp)) {
                  $timeInput.val(savedTimestamp.slice(0, 16));
              } else if (/^\d+$/.test(savedTimestamp)) {
                  var d = new Date(parseInt(savedTimestamp, 10) * 1000);
                  if (!isNaN(d.getTime())) {
                      var year = d.getFullYear();
                      var month = String(d.getMonth() + 1).padStart(2, '0');
                      var day = String(d.getDate()).padStart(2, '0');
                      var hours = String(d.getHours()).padStart(2, '0');
                      var minutes = String(d.getMinutes()).padStart(2, '0');
                      $timeInput.val(year + "-" + month + "-" + day + "T" + hours + ":" + minutes);
                  }
              }
          }
        } else {
          $content.html('<div style="padding:20px; text-align:center; color:red;"><p>Error loading options.</p></div>');
        }
      },
      error: function () {
        $content.html('<div style="padding:20px; text-align:center; color:red;"><p>Server error.</p></div>');
      },
    });
  });

  // Handle Event Logic Settings click (from badge)
  $(document).on("click", ".awpposts-badge-event_expiration_logic", function (e) {
    e.preventDefault();
    e.stopPropagation();
    awpposts_needs_reload = false;
    
    var $btn = $(this);
    var post_id = $btn.data("post-id");
    var nonce = $btn.closest(".awpposts-column-wrapper").find(".awpposts-open-modal-btn").data("nonce");

    awpposts_current_post_id = post_id;
    awpposts_current_nonce = nonce;

    var $modal = $("#awpposts-features-modal");
    var $content = $("#awpposts-modal-content");

    $content.html('<div style="padding:40px; text-align:center;"><span class="spinner is-active"></span><p style="margin-top:20px;">Loading event logic options...</p></div>');
    $modal.fadeIn(200);

    $.ajax({
      url: awpposts_ajax.ajax_url,
      type: "POST",
      dataType: "json",
      data: {
        action: "awpposts_get_event_logic_modal",
        post_id: post_id,
        security: nonce,
      },
      success: function (response) {
        if (response.success && response.data.html) {
          $content.html(response.data.html);
          updateModalCascadingDropdowns($content.find(".awpposts-event-logic-settings"));
        } else {
          $content.html('<div style="padding:20px; text-align:center; color:red;"><p>Error loading options.</p></div>');
        }
      },
      error: function () {
        $content.html('<div style="padding:20px; text-align:center; color:red;"><p>Server error.</p></div>');
      },
    });
  });

  // Handle Event Logic Save
  $(document).on("click", ".awpposts-event-logic-save-btn, .awpposts-event-logic-clear-btn", function (e) {
    e.preventDefault();
    var $btn = $(this);
    var post_id = $btn.data("post-id");
    var nonce = $btn.data("nonce");
    var isClear = $btn.hasClass('awpposts-event-logic-clear-btn');
    
    var $container = $btn.closest(".awpposts-event-logic-settings");
    var action_type = $container.find(".awpposts-event-logic-action-type").val();
    var target_action = $container.find(".awpposts-event-logic-target-action").val();
    var target_mother_feature = $container.find(".awpposts-event-logic-target-mother-feature").val();
    var target_state = $container.find(".awpposts-event-logic-target-state").val();

    var originalText = $btn.text();
    $btn.text("Saving...").prop("disabled", true);
    var $feedback = $container.find(".awpposts-event-logic-save-feedback");
    $feedback.hide();
    
    $.post(awpposts_ajax.ajax_url, {
      action: "awpposts_save_event_logic_modal",
      post_id: post_id,
      security: nonce,
      clear_override: isClear ? 'yes' : 'no',
      action_type: action_type,
      target_action: target_action,
      target_mother_feature: target_mother_feature,
      target_state: target_state
    }, function(response) {
        $btn.text(originalText).prop("disabled", false);
        if (response.success) {
          if (isClear) {
              $feedback.text("Cleared!").fadeIn().delay(2000).fadeOut();
          } else {
              $feedback.text("Saved!").fadeIn().delay(2000).fadeOut();
          }
        } else {
          showNotification(response.data || "Failed to save.", true);
        }
    }).fail(function() {
        $btn.text(originalText).prop("disabled", false);
        showNotification("Server error.", true);
    });
  });

  // Handle AST Feature selection change inside Modal
  $(document).on("change", ".awpposts-ast-feature-input", function () {
    var $select = $(this);
    var selectedFeature = $select.val();
    var $container = $select.closest(".awpposts-ast-settings");
    var featureOptions = $container.data("feature-options") || {};
    var currentTerms = $container.data("current-terms") || [];
    var $target_wrapper = $container.find(".awpposts-ast-target-wrapper");
    var $target_input = $container.find(".awpposts-ast-target-input");

    $target_input.empty().append('<option value="">-- Select Target State --</option>');

    if (selectedFeature && featureOptions[selectedFeature]) {
      var states = featureOptions[selectedFeature].states;
      $.each(states, function (index, state) {
        var isCurrent = false;
        if (state.value === 'open' && currentTerms.indexOf('closed') === -1) {
            isCurrent = true;
        } else if (state.value === 'closed' && currentTerms.indexOf('closed') !== -1) {
            isCurrent = true;
        } else if (state.value.indexOf('_off') !== -1) {
            var base = state.value.replace('_off', '');
            if (currentTerms.indexOf(base) === -1) {
                isCurrent = true;
            }
        } else if (currentTerms.indexOf(state.value) !== -1) {
            isCurrent = true;
        }
        
        if (!isCurrent) {
            $('<option></option>').val(state.value).text(state.label).appendTo($target_input);
        }
      });
      $target_wrapper.show();
    } else {
      $target_wrapper.hide();
    }
  });

  // Handle AST mode change to toggle Badge/Switcher options
  $(document).on("change", ".awpposts-ast-mode-input", function () {
    var $select = $(this);
    var mode = $select.val();
    var $container = $select.closest(".awpposts-ast-settings");
    var $badgeOptions = $container.find(".awpposts-ast-badge-options");
    var $switcherOptions = $container.find(".awpposts-ast-switcher-options");

    if (mode === 'badge') {
      $badgeOptions.show();
      $switcherOptions.hide();
    } else {
      $badgeOptions.hide();
      $switcherOptions.show();
    }
  });

  // Delegated cascading dropdowns for Event Logic Override Modal
  function updateModalCascadingDropdowns($settingsContainer) {
    if (!$settingsContainer || !$settingsContainer.length) return;

    var statesMap = $settingsContainer.data('states-map') || {};
    var $chain = $settingsContainer.find('.awpposts-logic-chain');
    var actionType = $chain.find('.awpposts-event-logic-action-type').val();

    if (actionType === 'change_status') {
      $chain.find('.awpposts-event-logic-target-action-wrap').show();
      var targetAction = $chain.find('.awpposts-event-logic-target-action').val();

      if (targetAction === 'switch_status') {
        $chain.find('.awpposts-event-logic-target-mother-feature-wrap').show();
        var motherFeature = $chain.find('.awpposts-event-logic-target-mother-feature').val();

        if (motherFeature && motherFeature !== '') {
          $chain.find('.awpposts-event-logic-target-state-wrap').show();

          var states = statesMap[motherFeature] || [];
          var $stateSelect = $chain.find('.awpposts-event-logic-target-state');
          var currentVal = $stateSelect.data('current-val') || $stateSelect.val();

          $stateSelect.empty();
          $('<option></option>').val('').text('-- Select State --').appendTo($stateSelect);

          $.each(states, function(i, state) {
            var $option = $('<option></option>').val(state.value).text(state.label);
            if (state.value === currentVal) {
              $option.prop('selected', true);
            }
            $stateSelect.append($option);
          });

          $stateSelect.data('current-val', '');
        } else {
          $chain.find('.awpposts-event-logic-target-state-wrap').hide();
        }
      } else {
        $chain.find('.awpposts-event-logic-target-mother-feature-wrap').hide();
        $chain.find('.awpposts-event-logic-target-state-wrap').hide();
      }
    } else {
      $chain.find('.awpposts-event-logic-target-action-wrap').hide();
      $chain.find('.awpposts-event-logic-target-mother-feature-wrap').hide();
      $chain.find('.awpposts-event-logic-target-state-wrap').hide();
    }
  }

  $(document).on('change', '.awpposts-event-logic-action-type, .awpposts-event-logic-target-action, .awpposts-event-logic-target-mother-feature', function() {
    var $settingsContainer = $(this).closest('.awpposts-event-logic-settings');
    updateModalCascadingDropdowns($settingsContainer);
  });

});
