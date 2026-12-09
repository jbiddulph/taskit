# ZapTask MCP for Muse

The stateless Streamable HTTP endpoint is `POST /api/v1/mcp`. The connector supports OAuth authorization code with S256 PKCE, short-lived access tokens, and rotating refresh tokens. ZapTask exposes OAuth discovery through the endpoint's `WWW-Authenticate` challenge. Existing scoped company API keys can still use the read tools.

| OAuth scope | Tools |
| --- | --- |
| `projects.read` | `list_projects` |
| `tasks.read` | `list_tasks` |
| `tasks.write` | `create_task`, `update_task`, `get_task`, `list_users`, `list_tags`, `list_task_types`, `list_priorities`, `list_locations` (eligible plans), photo tools (when enabled) |
| `tasks.delete` | `delete_task` |
| `projects.write` | `create_project`, `update_project` |

Write tools require user consent and only operate on visible projects within the configured company. ZapTask attributes changes to the consenting user in activity history. Create requires a project ID and title. Create and update support description (notes), type, priority, assignee_id (company user), due_date (YYYY-MM-DD), tags (comma-separated), asset_id (active predefined location), location_address and status. Update requires a task ID and changes only provided fields. Null clears optional fields. Project moves transfer eligible direct subtasks to the destination board; inconsistent or nested subtask trees are rejected. Task deletion takes a task ID. Project creation accepts a name with an optional description and color. Project editing takes a project ID and changes to those fields.

## Configure staging

1. Run Laravel migrations and provision the Passport signing key pair with your deployment's secret manager. Use persistent `PASSPORT_PRIVATE_KEY` and `PASSPORT_PUBLIC_KEY` values across application instances.
2. Verify the exact HTTPS redirect URI in your Muse client. Create a public Passport client via `php artisan passport:client --public --name=Muse --redirect_uri=<verified-redirect-uri>`.
3. Set `MCP_OAUTH_CLIENT_ID` to the new client ID and `MCP_OAUTH_COMPANY_ID` to the pilot company's ID. Use a new client ID if changing the company. Public OAuth and discovery remain disabled until both are configured.
4. Supply the client ID to the Muse client and use the HTTPS ZapTask MCP URL from the Muse integration settings at `/settings/platform/muse`. This pilot uses a pre-registered public client.
5. Test discovery, browser sign-in, consent, tool listing, read and write in a disposable staging project, refresh and disconnect. **Revoke my Muse access** revokes your existing OAuth access tokens, refresh tokens and unused authorization codes for the connector.

Production rollout requires the actual Muse client to support this registration and OAuth flow and pass the staging exercise.

For the configured Muse client, set `MCP_OAUTH_OFFER_WRITE_SCOPES=true` to offer task and project write permissions and task deletion on interactive ZapTask consent even when Muse requests read scopes. Reconnect and approve the displayed permissions to obtain a new grant. Existing tokens keep their original scopes.

### Connect ChatGPT alongside Muse

Register a separate public Passport client using the exact redirect URI in the ChatGPT connection setup. Set `MCP_OAUTH_CHATGPT_CLIENT_ID` to its client ID and leave `MCP_OAUTH_CLIENT_ID` set to the Muse client ID. Both clients use the configured pilot company and existing Passport keys. ChatGPT receives the scopes it requests and the user approves. Use the matching revocation button in ZapTask to revoke one connector without revoking the other.

### Task photos (opt-in)

The tools upload_task_photo, replace_task_photo and remove_task_photo use the shared private Supabase task attachment store and require tasks.write and the same ownership as dashboard attachment edits. Upload and replacement require actual base64 JPEG, PNG or WebP bytes (maximum 2 MiB) and a filename; replacement/removal require the photo ID from get_task. The service does not fetch remote URLs. Never invent base64 data. Upload a task first, then attach the photo separately.

MCP_PHOTO_UPLOADS_ENABLED defaults to false. Provision a private Supabase bucket named task-attachments (or configure SUPABASE_TASK_ATTACHMENTS_BUCKET), and set SUPABASE_ACCESS_KEY_ID, SUPABASE_SECRET_ACCESS_KEY, SUPABASE_ENDPOINT (S3 endpoint), and SUPABASE_DEFAULT_REGION using server-only credentials. Dashboard uploads now use the same disk. Object keys are company_id/tasks/project_id/task_id/uuid.ext; references retain their original key after project moves. Existing local attachment paths remain readable where the files still exist. Run a persistent Laravel queue worker with retries for cleanup jobs. Verify private access, uploads, replacement, deletion and actual client file transfer in staging before deployment. Existing rich-text embedded image cleanup is not covered by attachment cleanup. Muse and ChatGPT file transfer is not yet verified. Do not expose the private disk publicly.
