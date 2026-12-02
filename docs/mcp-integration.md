# ZapTask MCP prototype

POST /api/v1/mcp using a dedicated scoped company API key in the Authorization: Bearer header. Use tasks.read and/or projects.read. Never use a broad production key for testing. Revoke the key after testing.

The stateless JSON-RPC prototype supports initialize, ping, tools/list and tools/call for list_tasks and list_projects. No writes are exposed. It reuses the existing platform authentication and controllers.

Example request body:
```json
{"jsonrpc":"2.0","id":1,"method":"tools/list"}
```

## Release gates

- Verify Meta Muse's actual connector protocol, registration and authentication requirements independently. Compatibility is not established.
- Add OAuth authorization and revocation if required; company API keys are not individual user consent.
- Test expired/revoked keys, missing permissions, session/PAT rejection, cross-company isolation, malformed requests and pagination.
- Review project/task visibility and minimise returned fields, including metadata and descriptions.
- Validate MCP transport, protocol negotiation, origin handling and client interoperability.
- Add user-facing integration settings and audited write operations only after the read-only security review.
- Run Laravel tests and a staging integration test before merging or deploying.
