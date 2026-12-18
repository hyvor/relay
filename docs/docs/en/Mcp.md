<script>
	import { Table, TableRow } from '@hyvor/design/components';
</script>

# MCP Server

The Hyvor Relay MCP server lets AI agents like Claude, ChatGPT, and Cursor work
with your projects using the [Model Context Protocol](https://modelcontextprotocol.io). You can
ask your agent to check the status of a domain, find out why an email bounced, remove an address
from the suppression list, or send an email.

The MCP server uses the [Console API](/docs/api-console) behind the scenes. It is open-source
at [hyvor/mcp](https://github.com/hyvor/mcp).

<ul>
<li>
<a href="#cloud">Connecting to Hyvor Relay Cloud</a>
</li>
<li>
<a href="#self-hosted">Connecting to a Self-hosted Instance</a>
</li>
<li>
<a href="#examples">Examples</a>
</li>
<li>
<a href="#tools">Tools</a>
</li>
<li>
<a href="#sending-emails">Sending Emails</a>
</li>
<li>
<a href="#faqs">FAQs</a>
</li>
</ul>

<h2 id="cloud">Connecting to Hyvor Relay Cloud</h2>

Add the following URL as a remote MCP server in your AI agent:

```
https://mcp.hyvor.com/relay
```

When you connect, you will be asked to log in with your HYVOR account. Then, select the
projects and permissions you want to give the agent. The agent can only see the tools
that the selected permissions allow.

For example, with Claude Code:

```bash
claude mcp add --transport http hyvor-relay https://mcp.hyvor.com/relay
```

<h2 id="self-hosted">Connecting to a Self-hosted Instance</h2>

On a self-hosted instance, the MCP server runs on your computer and connects to your instance
with a project API key. Create an API key at <strong>Console &rarr; API</strong> with the scopes
you want to give the agent. Then, add the MCP server. For example, with Claude Code:

```bash
claude mcp add hyvor-relay \
  -e HYVOR_RELAY_API_KEY=<your_api_key> \
  -e HYVOR_RELAY_URL=https://relay.example.com \
  -- npx -y @hyvor/mcp-relay
```

An API key can only access the project it was created in, and tools that need a scope the
key does not have will return an error. You can also run the MCP server over HTTP to share it
with your team. See the [README](https://github.com/hyvor/mcp#readme) for all the options.

You can use an API key with Hyvor Relay Cloud too. Just leave out `HYVOR_RELAY_URL`.

<h2 id="examples">Examples</h2>

Here are some things you can ask your agent:

- "Is my domain `example.com` verified? If not, which DNS record do I need to add?"
- "Why did the email to `jane@example.com` bounce yesterday?"
- "Show me the emails that failed to deliver in the last 24 hours."
- "Is `john@example.com` on the suppression list? If so, why? Remove it."
- "Are my webhooks failing? Show me the recent deliveries that returned an error."
- "Send a test email to the simulator that bounces."
- "Send an email from `orders@example.com` to `jane@example.com` to let them know that order #1234 has shipped."
- "Send the CSV of last month's bounces to `ops@example.com` as an attachment."

<h2 id="tools">Tools</h2>

These are the tools the MCP server provides, and the scope each one requires.

<Table columns="1.6fr 2fr 1.2fr">
<TableRow head>
<div>Tool</div>
<div>Description</div>
<div>Scope</div>
</TableRow>
<TableRow>
<div><code>relay_list_projects</code></div>
<div>List the projects the agent can use</div>
<div>-</div>
</TableRow>
<TableRow>
<div><code>relay_get_project</code></div>
<div>Get a project's name and send type</div>
<div><code>project.read</code></div>
</TableRow>
<TableRow>
<div><code>relay_create_project</code></div>
<div>Create a project (Cloud only)</div>
<div><code>org.projects.create</code></div>
</TableRow>
<TableRow>
<div><code>relay_list_domains</code></div>
<div>List domains and their status</div>
<div><code>domains.read</code></div>
</TableRow>
<TableRow>
<div><code>relay_get_domain</code></div>
<div>Get a domain and the DNS record to add</div>
<div><code>domains.read</code></div>
</TableRow>
<TableRow>
<div><code>relay_add_domain</code></div>
<div>Add a domain</div>
<div><code>domains.write</code></div>
</TableRow>
<TableRow>
<div><code>relay_verify_domain</code></div>
<div>Verify a pending domain</div>
<div><code>domains.write</code></div>
</TableRow>
<TableRow>
<div><code>relay_list_sends</code></div>
<div>List sent emails and their delivery status</div>
<div><code>sends.read</code></div>
</TableRow>
<TableRow>
<div><code>relay_get_send</code></div>
<div>Get an email with its delivery attempts and bounces</div>
<div><code>sends.read</code></div>
</TableRow>
<TableRow>
<div><code>relay_send_email</code></div>
<div>Send an email, with attachments</div>
<div><code>sends.send</code></div>
</TableRow>
<TableRow>
<div><code>relay_list_simulator_addresses</code></div>
<div>List the <a href="/docs/simulator">simulator</a> addresses for testing</div>
<div><code>sends.send</code></div>
</TableRow>
<TableRow>
<div><code>relay_list_suppressions</code></div>
<div>List suppressed addresses and why</div>
<div><code>suppressions.read</code></div>
</TableRow>
<TableRow>
<div><code>relay_remove_suppression</code></div>
<div>Remove an address from the suppression list</div>
<div><code>suppressions.write</code></div>
</TableRow>
<TableRow>
<div><code>relay_list_webhook_deliveries</code></div>
<div>List recent <a href="/docs/webhooks">webhook</a> deliveries and responses</div>
<div><code>webhooks.read</code></div>
</TableRow>
</Table>

<h2 id="sending-emails">Sending Emails</h2>

Before sending an email, the agent shows you what it will send (from, to, subject, body,
and attachments) and asks you to confirm. Sent emails cannot be recalled, so check the
details before you confirm.

To test without sending emails to real people, ask the agent to send to the
[simulator](/docs/simulator). For example, "send a test email that bounces". On a
self-hosted instance, set `HYVOR_RELAY_SIMULATOR_DOMAIN` to the domain of your simulator.

<h3 id="attachments">Attachments</h3>

The agent can attach files to an email, up to 10 files of 7.5 MB each. It can attach
files it creates, like a CSV report or a calendar invite. When the MCP server runs on your
computer, it can attach files from your computer too. For example, "attach
`~/Downloads/invoice.pdf` to the email".

When connected to Hyvor Relay Cloud, the agent has to send the whole file within the request,
so only small images and PDFs can be attached. To show an image in the email, link to a hosted
image in the HTML body instead.

<h2 id="faqs">FAQs</h2>

**Which AI agents are supported?** <br />
Any agent that supports MCP, such as Claude, ChatGPT, Cursor, and VS Code. To connect to
Hyvor Relay Cloud with your HYVOR account, the agent must support remote MCP servers with
OAuth and CIMD support.

**Can I give the agent read-only access?** <br />
Yes. Only select the read permissions when you connect, or create an API key with only the
read scopes. When using an API key, you can also set `HYVOR_RELAY_READ_ONLY=1` to hide the
tools that send, write, or create.

**Can the agent use more than one project?** <br />
Yes, on Hyvor Relay Cloud, if you select more than one project when you connect. An API key
can only use its own project.
