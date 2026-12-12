/**
 * The MCP audit endpoints of the API client — getMcpActivity (MCP-06).
 *
 * The panel's read surface over the extension's audit store
 * (extensions/mcp/panel-audit.php): the MCP-05 records, filterable by
 * actor and tool, newest first, paginated under the house cap. Same slice
 * shape as the neighbours — the methods land on ApiClient.prototype, the
 * wire is the endpoint's (PILLAR-07).
 */

Object.assign(ApiClient.prototype, {
	async getMcpActivity(params = {}) {
		return this.get(this.path("/extensions/mcp/panel-audit.php"), params);
	},
});
