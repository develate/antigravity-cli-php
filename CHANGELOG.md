# Changelog

## 2026-12-28

- Reviewed stable CLI releases through 1.6.4.
- Fix `Mcp::list()` reporting the table header as a server named `NAME`.
- Fix command timeouts being thrown as `AntigravityNotFound`. They now throw `ProcessTimedOut`, without repeating the command line.
- `Plugins::list()` returns plugin names instead of every output line, and an empty list when none are installed. Callers that parsed the raw lines need to adapt.
- `Mcp::add()` and `addHttp()` reject HTTP URLs with credentials or an empty port.
- Add `limit` and `sort` to `conversations()`, and `Result::$diagnostics` with the turn's stderr.
- Pass an explicit `report()` or `quota()` timeout to the CLI as `--print-timeout`.

## 2026-12-18

- Reviewed stable CLI releases through 1.6.0. Request Default mode via per-session settings, reject unexpected conversation changes on resume and discard empty usage baselines.
- Preserve documented result statuses, structured responses, schemas, command output and checkpoint steps. Recognize Orchestrator names and distinguish custom model URLs from fixed effort variants.
- Add explicit read-only login status, quota output and saved conversation commands. Credential and history changes remain user-managed.

## 1.3.0 - 2026-11-19

- Align the SDK with the published CLI 1.5.12 baseline: add Auto/Default modes and XHigh/Max effort, omit saved effort for newer fixed Gemini variants and documented Orchestrator slugs, and preserve unknown-model pass-through.
- Expose `finishedReason` on result events/results without changing status or exit handling; retain standalone report and quota exit codes, treating failed quota commands as unavailable.
- Clarify inherited defaults, permission bypass restrictions, sandbox requests, API-key/ADC authentication, plugin ZIP/URL validation, and persistent-process timeout semantics. Live CLI enforcement remains unverified.

## 1.2.0 - 2026-09-08

- Extend MCP registration with stdio and HTTP helpers, environment variables, HTTP headers, transport selection, and input validation while preserving existing `add()` calls.

## 1.1.0 - 2026-09-08

- Add process-free `ModelCapabilities::supportsReasoningEffort($slug)` and `ModelInfo::supportsReasoningEffort()` for composer choices. Omit unsupported effort flags for verified Claude models and explicit Gemini variants, including resumed sessions; preserve unknown/custom/default pass-through behavior.

## 1.0.0 - 2026-09-06

- Initial release: headless `agy` runs, persistent sessions, resume by conversation id, MCP and plugin management, and the `/usage` quota report.
