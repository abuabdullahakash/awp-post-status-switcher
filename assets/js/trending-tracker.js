/**
 * Dynamic Time-decay Sorting Tracker
 * 
 * Securely pings the WordPress REST API to track post views for trending logic.
 * Delayed execution ensures 0 impact on Core Web Vitals (LCP/FCP).
 */
document.addEventListener('DOMContentLoaded', function() {
	// Guard against missing localized data (e.g. if script loaded without PHP context)
	if (typeof awpposts_trending_data === 'undefined') {
		return;
	}

	// Delay execution by 2000ms to ensure page renders instantly
	setTimeout(function() {
		fetch(awpposts_trending_data.rest_url, {
			method: 'POST',
			headers: {
				'X-WP-Nonce': awpposts_trending_data.nonce,
				'Content-Type': 'application/json'
			}
		}).catch(function(error) {
			// Silently fail if tracker is blocked (e.g. by adblockers)
		});
	}, 2000);
});
