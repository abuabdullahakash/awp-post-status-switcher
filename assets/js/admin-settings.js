/* AWP Post Status Switcher - Admin Settings Page Script */
/* global awpposts_vars, ajaxurl */

jQuery( document ).ready( function( $ ) {
	'use strict';

	window.awpposts_saved_feature_listings = awpposts_vars.saved_feature_listings || {};

	// -------------------------------------------------------------------------
	// Card / Pill checkbox class toggling
	// -------------------------------------------------------------------------
	function toggleCardClass() {
		if ( $( this ).is( ':checked' ) ) {
			$( this ).closest( '.awpposts-checkbox-card' ).addClass( 'is-checked' );
			$( this ).closest( '.awpposts-pill-card' ).addClass( 'is-checked' );
		} else {
			$( this ).closest( '.awpposts-checkbox-card' ).removeClass( 'is-checked' );
			$( this ).closest( '.awpposts-pill-card' ).removeClass( 'is-checked' );
		}
	}

	$( document ).on( 'change', '.awpposts-checkbox-card input[type=checkbox]', toggleCardClass );
	$( document ).on( 'change', '.awpposts-pill-card input[type=checkbox]', toggleCardClass );

	// -------------------------------------------------------------------------
	// Feature search / filter / pagination
	// -------------------------------------------------------------------------
	var itemsPerPage = 16;
	var currentPage  = 1;

	function filterFeatures( resetPage ) {
		if ( resetPage ) {
			currentPage = 1;
		}

		var searchVal  = $( '#awpposts-feature-search' ).val().toLowerCase();
		var websiteVal = $( '#awpposts-website-filter' ).val();
		var actionVal  = $( '#awpposts-action-filter' ).val();

		var $all_grid    = $( '#awpposts-all-features-grid' );
		var hasPagination = $all_grid.length > 0;
		var visibleItems = [];

		$( '.awpposts-feature-box' ).each( function() {
			var $box          = $( this );
			var isPaginatedBox = hasPagination && $box.closest( '#awpposts-all-features-grid' ).length > 0;

			var text    = $box.find( '.awpposts-feature-title' ).text().toLowerCase();
			var desc    = $box.find( '.awpposts-info-tooltip' ).attr( 'title' );
			desc         = desc ? desc.toLowerCase() : '';

			var website = $box.data( 'website' );
			var action  = $box.data( 'action' );

			var matchSearch  = text.includes( searchVal ) || desc.includes( searchVal );
			var matchWebsite = ( websiteVal === '' || websiteVal === undefined || website === websiteVal );
			var matchAction  = ( actionVal === '' || actionVal === undefined || action === actionVal );

			if ( matchSearch && matchWebsite && matchAction ) {
				if ( isPaginatedBox ) {
					visibleItems.push( $box[0] );
					$box.hide();
				} else {
					$box.show();
				}
			} else {
				$box.hide();
			}
		} );

		if ( hasPagination ) {
			renderPagination( visibleItems.length );
			showPage( visibleItems, currentPage );
		}
	}

	function showPage( items, page ) {
		var startIndex = ( page - 1 ) * itemsPerPage;
		var endIndex   = startIndex + itemsPerPage;
		var toShow     = items.slice( startIndex, endIndex );
		$( toShow ).fadeIn( 300 );
	}

	function renderPagination( totalItems ) {
		var totalPages  = Math.ceil( totalItems / itemsPerPage );
		var $pagination = $( '#awpposts-features-pagination' );
		$pagination.empty();

		if ( totalPages <= 1 ) {
			return;
		}

		for ( var i = 1; i <= totalPages; i++ ) {
			var isActive     = i === currentPage;
			var cssClass     = isActive ? 'awpposts-page-btn awpposts-page-active' : 'awpposts-page-btn';
			var baseStyle    = 'padding: 6px 14px; border-radius: 6px; border: 1px solid; cursor: pointer; font-weight: 500; font-size: 13px; transition: all 0.2s;';
			var activeStyle  = 'background-color: #3b82f6; color: #fff; border-color: #3b82f6;';
			var inactiveStyle = 'background-color: #fff; color: #64748b; border-color: #e2e8f0;';

			var $btn = $( '<button type="button" class="' + cssClass + '" style="' + baseStyle + ( isActive ? activeStyle : inactiveStyle ) + '">' + i + '</button>' );

			if ( ! isActive ) {
				$btn.on( 'mouseenter', function() {
					$( this ).css( { 'background-color': '#f8fafc', 'color': '#0f172a' } );
				} ).on( 'mouseleave', function() {
					$( this ).css( { 'background-color': '#fff', 'color': '#64748b' } );
				} );
			}

			$btn.on( 'click', ( function( page ) {
				return function( e ) {
					e.preventDefault();
					currentPage = page;
					$( '#awpposts-all-features-grid .awpposts-feature-box:visible' ).fadeOut( 200, function() {
						if ( $( '#awpposts-all-features-grid .awpposts-feature-box:animated' ).length === 0 ) {
							filterFeatures( false );
							var $grid = $( '#awpposts-all-features-grid' );
							if ( $grid.length ) {
								$( 'html, body' ).animate( { scrollTop: $grid.offset().top - 90 }, 300 );
							}
						}
					} );
					if ( $( '#awpposts-all-features-grid .awpposts-feature-box:visible' ).length === 0 ) {
						filterFeatures( false );
					}
				};
			} )( i ) );

			$pagination.append( $btn );
		}
	}

	// Initial run to set up pagination.
	filterFeatures( true );

	$( '#awpposts-feature-search' ).on( 'input', function() { filterFeatures( true ); } );
	$( '#awpposts-website-filter' ).on( 'change', function() { filterFeatures( true ); } );
	$( '#awpposts-action-filter' ).on( 'change', function() { filterFeatures( true ); } );

	// -------------------------------------------------------------------------
	// Enable-feature toggle (global / category)
	// -------------------------------------------------------------------------
	$( '.awpposts-enable-feature-toggle' ).on( 'change', function( e ) {
		if ( e.originalEvent === undefined && $( this ).data( 'is-syncing' ) ) {
			return;
		}

		var isChecked = $( this ).is( ':checked' );
		var val       = $( this ).val();
		var $box      = $( this ).closest( '.awpposts-feature-box' );
		var isGlobal  = $( this ).data( 'is-global' );
		var category  = $( this ).data( 'category' );

		// Sync across all checkboxes with the same value.
		var $others = $( '.awpposts-enable-feature-toggle' ).filter( function() {
			return $( this ).val() === val;
		} ).not( this );
		if ( $others.length ) {
			$others.data( 'is-syncing', true );
			$others.prop( 'checked', isChecked );
			$others.each( function() {
				var $other_box = $( this ).closest( '.awpposts-feature-box' );
				if ( isChecked ) {
					$other_box.addClass( 'is-enabled' );
					$other_box.find( '.awpposts-feature-settings' ).slideDown( 200 );
				} else {
					$other_box.removeClass( 'is-enabled' );
					$other_box.find( '.awpposts-feature-settings' ).slideUp( 200 );
				}
			} );
			$others.data( 'is-syncing', false );
		}

		if ( isChecked ) {
			$box.addClass( 'is-enabled' );
			$box.find( '.awpposts-feature-settings' ).slideDown( 200 );
		} else {
			$box.removeClass( 'is-enabled' );
			$box.find( '.awpposts-feature-settings' ).slideUp( 200 );
			if ( $box.hasClass( 'awpposts-active-feature-box' ) ) {
				$box.fadeOut( 300, function() { $( this ).remove(); } );
			}
		}

		// Auto-save when toggled from global feature manager.
		if ( isGlobal === true || isGlobal === 'true' ) {
			var $form    = $( this ).closest( 'form' );
			var $referer = $form.find( 'input[name="_wp_http_referer"]' );

			if ( $referer.length > 0 ) {
				if ( isChecked && category && category !== 'custom' ) {
					var currentUrl = $referer.val();
					var newUrl;
					if ( currentUrl.indexOf( 'tab=' ) !== -1 ) {
						newUrl = currentUrl.replace( /tab=[^&]+/, 'tab=' + category );
					} else {
						newUrl = currentUrl + ( currentUrl.indexOf( '?' ) !== -1 ? '&' : '?' ) + 'tab=' + category;
					}
					$referer.val( newUrl );
				}

				setTimeout( function() {
					$form.submit();
				}, 300 );
			}
		}
	} );

	// -------------------------------------------------------------------------
	// Dynamic listings render (for per-feature listing selectors)
	// -------------------------------------------------------------------------
	function renderFeatureListings() {
		var allListings = awpposts_vars.listings || [];

		$( '.awpposts-multi-filter-container' ).each( function() {
			var $container     = $( this );
			var featureKey     = $container.data( 'feature' );
			var $listings_wrap = $container.find( '.awpposts-dynamic-listings-wrap' );

			// Preserve currently checked listing IDs in DOM before re-rendering
			var $existingInputs = $listings_wrap.find( 'input[type=checkbox]' );
			if ( $existingInputs.length > 0 ) {
				var currentChecked = [];
				$existingInputs.filter( ':checked' ).each( function() {
					currentChecked.push( parseInt( $( this ).val(), 10 ) );
				} );
				window.awpposts_saved_feature_listings[ featureKey ] = currentChecked;
			}

			var selectedPTs = [];
			$container.closest( '.awpposts-feature-box' ).find( '.awpposts-pill-grid .awpposts-pill-card input:checked' ).each( function() {
				selectedPTs.push( $( this ).val() );
			} );

			if ( selectedPTs.length === 0 ) {
				$container.hide();
				return;
			} else {
				$container.show();
			}

			var $fragment      = $( document.createDocumentFragment() );
			var hasAnyListings = false;
			var savedArr       = ( window.awpposts_saved_feature_listings && window.awpposts_saved_feature_listings[ featureKey ] ) || [];

			selectedPTs.forEach( function( pt ) {
				var $ptCard = $container.closest( '.awpposts-feature-box' ).find( '.awpposts-pill-grid .awpposts-pill-card input[type=checkbox]' ).filter( function() {
					return $( this ).val() === pt;
				} );
				var ptLabel    = $ptCard.siblings( '.awpposts-pill-name' ).text() || pt;
				var ptListings = allListings.filter( function( l ) { return l.post_type === pt; } );

				if ( ptListings.length > 0 ) {
					hasAnyListings = true;
					var $group = $( '<div style="margin-bottom:15px; background:#f8fafc; padding:15px; border-radius:8px; border:1px solid #e2e8f0;"></div>' );
					$( '<h5 style="margin:0 0 12px 0; font-size:13px; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:0.5px;"></h5>' )
						.text( ptLabel + ' Listings' )
						.appendTo( $group );

					var $row = $( '<div style="display: flex; gap: 10px; flex-wrap: wrap;"></div>' ).appendTo( $group );

					ptListings.forEach( function( l ) {
						var isChecked = savedArr.indexOf( parseInt( l.id, 10 ) ) !== -1 || savedArr.indexOf( l.id.toString() ) !== -1;
						var $label    = $( '<label class="awpposts-pill-card awpposts-listing-pill" style="margin:0;"></label>' );
						if ( isChecked ) {
							$label.addClass( 'is-checked' );
						}
						$( '<input type="checkbox" />' )
							.attr( 'name', 'awpposts_feature_listings[' + featureKey + '][]' )
							.attr( 'value', l.id )
							.prop( 'checked', isChecked )
							.appendTo( $label );
						$label.append( document.createTextNode( ' 🎨 ' ) );
						$( '<span class="awpposts-pill-name" style="margin-left:5px;"></span>' )
							.text( l.title )
							.appendTo( $label );
						$row.append( $label );
					} );

					$fragment.append( $group );
				}
			} );

			if ( ! hasAnyListings ) {
				$container.hide();
			} else {
				$container.show();
				$listings_wrap.empty().append( $fragment );
			}
		} );
	}

	// Load on init.
	setTimeout( renderFeatureListings, 100 );

	// Re-render when a post type is toggled.
	$( document ).on( 'change', '.awpposts-pill-grid .awpposts-pill-card input[type=checkbox]', function() {
		renderFeatureListings();
	} );

	// -------------------------------------------------------------------------
	// Feature Builder — Add custom feature
	// -------------------------------------------------------------------------
	$( '#awpposts-add-custom-feature' ).on( 'click', function( e ) {
		e.preventDefault();
		var $btn     = $( this );
		var label    = $( '#awpposts_feature_label' ).val();
		var icon     = $( '#awpposts_feature_icon' ).val();
		var behavior = $( '#awpposts_feature_behavior' ).val();

		if ( ! label ) {
			alert( 'Feature Label is required' );
			return;
		}

		$btn.text( 'Saving...' );

		$.ajax( {
			url: ajaxurl,
			type: 'POST',
			data: {
				action: 'awpposts_add_custom_feature',
				nonce: awpposts_vars.nonce,
				feature_label: label,
				feature_icon: icon,
				feature_behavior: behavior
			},
			success: function( response ) {
				if ( response.success ) {
					window.location.reload();
				} else {
					alert( 'Error saving feature' );
					$btn.text( 'Add Feature' );
				}
			}
		} );
	} );

	// -------------------------------------------------------------------------
	// Feature Builder — Delete custom feature
	// -------------------------------------------------------------------------
	$( '.awpposts-delete-custom-feature' ).on( 'click', function( e ) {
		e.preventDefault();
		if ( ! confirm( 'Are you sure you want to delete this feature?' ) ) {
			return;
		}

		var key   = $( this ).data( 'key' );
		var $card = $( this ).closest( '.awpposts-feature-box' );

		$.ajax( {
			url: ajaxurl,
			type: 'POST',
			data: {
				action: 'awpposts_delete_custom_feature',
				nonce: awpposts_vars.nonce,
				feature_key: key
			},
			success: function( response ) {
				if ( response.success ) {
					$card.fadeOut();
				}
			}
		} );
	} );

	// -------------------------------------------------------------------------
	// JetEngine CPT Drafting — confirmation popup
	// -------------------------------------------------------------------------
	$( document ).on( 'change', '.awpposts-je-draft-cb', function( e ) {
		var $cb     = $( this );
		var checked = $cb.is( ':checked' );
		var name    = $cb.data( 'name' );

		if ( checked ) {
			if ( ! confirm( "Warning: Are you sure you want to DRAFT the '" + name + "' Custom Post Type? It will temporarily disappear from the WP Admin menu and all website forms. You can restore it by unchecking this box later." ) ) {
				$cb.prop( 'checked', false );
			}
		}
	} );

	// -------------------------------------------------------------------------
	// Geo-Database Sync & Migration
	// -------------------------------------------------------------------------
	$( '#awpposts-geo-sync-btn' ).on( 'click', function( e ) {
		e.preventDefault();

		var $btn      = $( this );
		var $status   = $( '.awpposts-geo-sync-status' );
		var $text     = $status.find( '.status-text' );
		var $progress = $( '.awpposts-geo-sync-progress' );
		var $bar      = $progress.find( '.progress-bar' );

		$btn.prop( 'disabled', true );
		$status.show();
		$progress.show();
		$text.text( 'Calculating total posts...' );
		$bar.css( 'width', '5%' );

		$.post( ajaxurl, {
			action: 'awpposts_get_geo_sync_total',
			_ajax_nonce: awpposts_vars.geo_sync_nonce
		}, function( response ) {
			if ( response.success ) {
				var total = response.data.total;
				if ( total === 0 ) {
					$text.text( 'No posts found to sync.' );
					$bar.css( 'width', '100%' ).css( 'background', '#10b981' );
					$status.find( '.dashicons' ).removeClass( 'dashicons-update-alt' ).addClass( 'dashicons-yes' );
					setTimeout( function() { $btn.prop( 'disabled', false ); }, 2000 );
					return;
				}
				processBatch( 0, total, $text, $bar, $btn, $status );
			} else {
				alert( 'Error: ' + response.data );
				$btn.prop( 'disabled', false );
			}
		} ).fail( function() {
			alert( 'Server error.' );
			$btn.prop( 'disabled', false );
		} );
	} );

	function processBatch( offset, total, $text, $bar, $btn, $status ) {
		$.post( ajaxurl, {
			action: 'awpposts_sync_geo_data',
			offset: offset,
			_ajax_nonce: awpposts_vars.geo_sync_nonce
		}, function( response ) {
			if ( response.success ) {
				var next_offset = response.data.next_offset;
				var percentage  = Math.round( ( next_offset / total ) * 100 );
				if ( percentage > 100 ) {
					percentage = 100;
				}

				$text.text( 'Syncing... ' + next_offset + ' / ' + total + ' (' + percentage + '%)' );
				$bar.css( 'width', percentage + '%' );

				if ( response.data.is_done ) {
					$text.text( 'Sync Complete! ' + total + ' posts processed.' );
					$bar.css( 'background', '#10b981' );
					$status.find( '.dashicons' ).css( 'animation', 'none' ).removeClass( 'dashicons-update-alt' ).addClass( 'dashicons-yes' );
					setTimeout( function() { $btn.prop( 'disabled', false ); }, 2000 );
				} else {
					processBatch( next_offset, total, $text, $bar, $btn, $status );
				}
			} else {
				alert( 'Error: ' + response.data );
				$btn.prop( 'disabled', false );
			}
		} ).fail( function() {
			alert( 'Server timeout or error. Try resuming.' );
			$btn.prop( 'disabled', false );
		} );
	}

	// -------------------------------------------------------------------------
	// Tab switching & Progressive Disclosure
	// -------------------------------------------------------------------------
	$('.nav-tab').on('click', function(e) {
		e.preventDefault();
		var target = $(this).attr('href');
		
		$('.nav-tab').removeClass('nav-tab-active');
		$(this).addClass('nav-tab-active');
		
		$('.awpposts-tab-content').removeClass('active');
		$(target).addClass('active');
	});

	// Progressive Disclosure for Trending Source
	var $trendingSource = $('select[name="awpposts_feature_extra_settings[trending_posts][trending_source]"]');
	if ( $trendingSource.length ) {
		function updateTrendingUI() {
			var val = $trendingSource.val();
			
			// Hide all first
			$('.awpposts-setting-auto_helper, .awpposts-setting-custom_meta_key, .awpposts-setting-builtin_exclude_roles, .awpposts-setting-builtin_count_strategy, .awpposts-setting-sync_strategy').hide();
			
			if ( 'auto' === val ) {
				$('.awpposts-setting-auto_helper').fadeIn(200);
			} else if ( 'builtin' === val ) {
				$('.awpposts-setting-builtin_exclude_roles, .awpposts-setting-builtin_count_strategy, .awpposts-setting-sync_strategy').fadeIn(200);
			} else if ( 'custom' === val ) {
				$('.awpposts-setting-custom_meta_key').fadeIn(200);
			}
		}
		
		// Run on load
		updateTrendingUI();
		
		// Run on change
		$trendingSource.on('change', updateTrendingUI);
	}

	// -------------------------------------------------------------------------
	// Event & Expiration Logic Rules UI
	// -------------------------------------------------------------------------
	if ( $('.awpposts-event-rules-container').length > 0 ) {
		let ruleIndex = 999; // Arbitrary high number for new rows

		// Add Taxonomy Target
		$('#awpposts-add-target-btn').on('click', function(e) {
			e.preventDefault();
			ruleIndex++;
			let templateHtml = $('#awpposts-tax-rule-template').html();
			templateHtml = templateHtml.replace(/__INDEX__/g, ruleIndex);
			
			let $newRow = $(templateHtml);
			// Enable disabled inputs
			$newRow.find('input, select').prop('disabled', false);
			$('#awpposts-taxonomy-rules-list').append($newRow);
			
			// Initialize dropdowns for the new row
			$newRow.find('.awpposts-action-type-select').trigger('change');
		});

		// Remove Rule with Confirmation
		$(document).on('click', '.awpposts-remove-rule', function(e) {
			e.preventDefault();
			let confirmMsg = 'Are you sure you want to remove this specific target?';
			if ( typeof awpposts_events_data !== 'undefined' && awpposts_events_data.i18n && awpposts_events_data.i18n.confirm_delete ) {
				confirmMsg = awpposts_events_data.i18n.confirm_delete;
			}
			if ( confirm(confirmMsg) ) {
				$(this).closest('.awpposts-rule-block').fadeOut(300, function() {
					$(this).remove();
				});
			}
		});

		// Handle Cascading Logic
		function updateCascadingDropdowns($container) {
			let actionType = $container.find('.awpposts-action-type-select').val();
			
			if ( actionType === 'change_status' ) {
				$container.find('.awpposts-target-action-wrap').show();
				let targetAction = $container.find('.awpposts-target-action-select').val();
				
				if ( targetAction === 'switch_status' ) {
					$container.find('.awpposts-target-mother-feature-wrap').show();
					
					let motherFeature = $container.find('.awpposts-target-mother-feature-select').val();
					if ( motherFeature && motherFeature !== '' ) {
						$container.find('.awpposts-target-state-wrap').show();
						
						// Populate state dropdown
						if ( typeof awpposts_events_data !== 'undefined' && awpposts_events_data.states_map ) {
							let states = awpposts_events_data.states_map[motherFeature] || [];
							let $stateSelect = $container.find('.awpposts-target-state-select');
							let currentVal = $stateSelect.data('current-val') || $stateSelect.val();
							
							$stateSelect.empty();
							
							let selectLabel = '-- Select State --';
							if ( awpposts_events_data.i18n && awpposts_events_data.i18n.select_state ) {
								selectLabel = awpposts_events_data.i18n.select_state;
							}
							
							$stateSelect.append($('<option></option>').attr('value', '').text(selectLabel));
							
							$.each(states, function(i, state) {
								let $option = $('<option></option>').attr('value', state.value).text(state.label);
								if ( state.value === currentVal ) {
									$option.prop('selected', true);
								}
								$stateSelect.append($option);
							});
							
							// Clear current-val so it doesn't stick when feature changes
							$stateSelect.data('current-val', '');
						}
					} else {
						$container.find('.awpposts-target-state-wrap').hide();
					}
				} else {
					$container.find('.awpposts-target-mother-feature-wrap').hide();
					$container.find('.awpposts-target-state-wrap').hide();
				}
			} else {
				$container.find('.awpposts-target-action-wrap').hide();
				$container.find('.awpposts-target-mother-feature-wrap').hide();
				$container.find('.awpposts-target-state-wrap').hide();
			}
		}

		$(document).on('change', '.awpposts-action-type-select, .awpposts-target-action-select, .awpposts-target-mother-feature-select', function() {
			let $container = $(this).closest('.awpposts-logic-chain');
			updateCascadingDropdowns($container);
		});

		// Initialize all rows on load
		$('.awpposts-logic-chain').each(function() {
			updateCascadingDropdowns($(this));
		});
	}

} );

