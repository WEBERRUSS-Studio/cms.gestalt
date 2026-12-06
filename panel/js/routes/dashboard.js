/**
 * The dashboard route module (QUALITY-02, route wave, task #10).
 *
 * Moved verbatim out of the app.js IIFE on 2026-12-06: the /dashboard
 * handler (old region 605-621) and the "/" default-route redirect (old
 * initRoutes() tail, re-indented by one tab — whitespace only). The
 * registration order is unchanged: both register before the first route
 * resolution, like every extracted route.
 * 
 * Seam: renderDashboard stays in app.js — the refresh path calls it too
 * (measured) — and arrives injected, together with the
 * DASHBOARD_ACTIVITY_LIMIT constant; api stays a bare window global.
 * 
 * Characterized by tests/panelDashboardRoutes.test.js, written against
 * this seam before the move.
 */

export function register(router, ctx) {
	const {
		setBreadcrumbs,
		setActiveNav,
		showLoading,
		hideLoading,
		DASHBOARD_ACTIVITY_LIMIT,
		renderDashboard,
	} = ctx;

	router.register("/dashboard", async () => {
		setBreadcrumbs([]);
		setActiveNav("dashboard");
		showLoading();
		try {
			const res = await api.getActivityLog(1, DASHBOARD_ACTIVITY_LIMIT);
			if (res.success) {
				renderDashboard(res.data);
			}
		} catch (err) {
			console.error("Dashboard error:", err);
		} finally {
			hideLoading();
		}
	});

	// Default route: redirect "/" → "/dashboard" so the panel never
	// shows a blank content area after a page reload without a hash.
	router.register("/", async () => {
		router.navigate("/dashboard");
	});
}
