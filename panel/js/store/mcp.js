/**
 * The MCP activity domain of the Store — loadMcpActivity (MCP-06).
 *
 * Same slice shape as the neighbours: the method lands on Store.prototype,
 * the state key is `mcpActivity` ({records, pagination} — the endpoint's
 * answer verbatim, catalog §8's shape). Unlike loadApiTokens this slice
 * rethrows instead of swallowing (storeActions' TRANSPARENT set, the
 * deliberate exception): the refusal's own message — the extension
 * deactivated, the permission missing — IS the finding a reviewer needs.
 * The throw never reaches a bare click handler: the route owns the load
 * failure (its catch branch shows it), the filter action toasts it.
 */

Object.assign(Store.prototype, {
	async loadMcpActivity(filters = {}) {
		const res = await api.getMcpActivity(filters);
		if (!res.success) {
			throw new Error(res.message || "Failed to load MCP activity");
		}
		this.set("mcpActivity", {
			records: res.records || [],
			pagination: res.pagination || {},
		});
		return res;
	},
});
