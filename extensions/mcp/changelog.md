# Changelog — mcp

All notable changes to this extension are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/), this project adheres to [Semantic Versioning](https://semver.org/).

## [0.1.0] - 2026-12-12

### Added
- First release (MCP-02): the endpoint skeleton with the full gate chain,
  in catalog order — POST-only, switch contract (deactivated = inert, 404),
  protocol version by name (`2026-07-28`, refused with the supported list),
  Origin guard, permission gate (`mcp.read`, token scope ∩ role), the
  namespace's own finite-expiry rule at the surface (legacy-store gate,
  403), the endpoint's rate-limit bucket (`mcp:call`, 429), and the
  method/name header matching. `server/discover` answers the capability
  document; `tools/list` the honest empty registry; `tools/call` refuses
  unknown tools (-32602). The tool registry arrives with MCP-03.
