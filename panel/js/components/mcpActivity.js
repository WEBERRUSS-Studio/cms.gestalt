/**
 * MCP-06 — the MCP activity view: table renderer + filter action.
 *
 * The route (routes/admin.js, /mcp-activity) renders the skeleton; this
 * module owns the two acts on it — rendering the records and re-applying
 * the filters. Same classic-script IIFE shape as components/userTokenActions.js:
 * free variables (store, i18n, escapeHtml, showLoading, hideLoading,
 * registerAction) are window globals resolved at call time.
 *
 * The records are the catalog §8 shape verbatim (actor, tool, target,
 * result, timestamp — names and ids only, never bodies or field values);
 * the renderer shapes them, it does not widen. The store slice
 * (store/mcp.js) owns the fetch; the filter action reads the two inputs,
 * reloads with them and re-renders.
 */

(() => {
	/**
	 * The audit target is names and ids (collection, slug, file) — render
	 * the values that are there, joined; a missing target renders empty.
	 *
	 * @param {unknown} target
	 * @returns {string}
	 */
	const formatTarget = (target) => {
		if (!target || typeof target !== "object") return "";
		return Object.values(target)
			.filter((value) => typeof value === "string" && value)
			.join(" / ");
	};

	/**
	 * One record, the catalog §8 shape verbatim (names and ids only —
	 * never bodies or field values); every cell renders escaped, the
	 * records are server data.
	 */
	const renderMcpActivityRow = (r) => `
		<tr>
			<td>${r.ts ? new Date(r.ts).toLocaleString() : ""}</td>
			<td><strong>${escapeHtml(String(r.actor ?? ""))}</strong></td>
			<td><code>${escapeHtml(String(r.tool ?? ""))}</code></td>
			<td>${escapeHtml(formatTarget(r.target))}</td>
			<td><span class="badge">${escapeHtml(String(r.result ?? ""))}</span></td>
		</tr>`;

	/**
	 * The count line under the filters: shown of total — the cap discloses
	 * itself instead of truncating silently.
	 */
	const updateMcpActivityCount = (countEl, state, shown) => {
		if (!countEl) return;
		const pagination = (state && state.pagination) || {};
		countEl.textContent = i18n.t("mcp_activity.count", {
			shown,
			total: pagination.total ?? shown,
		});
	};

	window.renderMcpActivityTable = () => {
		const listEl = document.getElementById("mcp-activity-list");
		const tbody = document.getElementById("mcp-activity-tbody");
		if (!listEl || !tbody) return;

		const state = store.state.mcpActivity;
		const records = (state && state.records) || [];
		const table = listEl.querySelector("table");
		const emptyEl = document.getElementById("mcp-activity-empty");
		const countEl = document.getElementById("mcp-activity-count");
		listEl.style.display = "";

		if (!records.length) {
			if (table) table.style.display = "none";
			if (emptyEl) emptyEl.style.display = "";
			if (countEl) countEl.textContent = "";
			tbody.innerHTML = "";
			return;
		}

		if (table) table.style.display = "";
		if (emptyEl) emptyEl.style.display = "none";
		updateMcpActivityCount(countEl, state, records.length);
		tbody.innerHTML = records.map(renderMcpActivityRow).join("");
	};

	const applyMcpActivityFilter = async () => {
		const actor =
			document.getElementById("mcp-activity-actor")?.value?.trim() || "";
		const tool =
			document.getElementById("mcp-activity-tool")?.value?.trim() || "";
		showLoading();
		try {
			await store.loadMcpActivity({ actor, tool });
			window.renderMcpActivityTable();
		} catch (err) {
			// The store slice is transparent on purpose (storeActions'
			// TRANSPARENT set): the refusal's own message — the extension
			// deactivated, the permission missing — is what a reviewer needs.
			showToast(err.message, "error");
		} finally {
			hideLoading();
		}
	};
	registerAction("applyMcpActivityFilter", applyMcpActivityFilter);
})();
