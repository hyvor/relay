<script>
	import { Table, TableRow } from '@hyvor/design/components';
</script>

# Testing with the Simulator

HYVOR runs a private SMTP simulator at `simulator.relay.hyvor.com`. Emails sent to
this domain are not delivered to any mailbox. Instead, the simulator responds with a pre-defined
result based on the recipient address, such as a successful delivery, a bounce, or a complaint.
You can use it to test how your application handles each case (for example, your
[webhook](/docs/webhooks) handlers) without sending emails to real people or harming your
sender reputation.

This simulator is only available on Hyvor Relay Cloud. If you are self-hosting, you can run your
own copy using [hyvor/smtp-simulator](https://github.com/hyvor/smtp-simulator)
and use its domain instead of `simulator.relay.hyvor.com` in the examples below.

<h2 id="usage">Usage</h2>

Send an email as usual, using the [API](/docs/send-emails) or
[SMTP](/docs/send-emails-smtp), from a verified domain to one of the addresses listed
below. For example, to simulate a hard bounce:

```json
{
    "from": "you@your-verified-domain.com",
    "to": "missing@simulator.relay.hyvor.com",
    "subject": "Testing a hard bounce",
    "body_text": "Hello!"
}
```

The local part of the address (the part before `@`) decides the result. It is
case-insensitive. Any other local part is rejected with `550 Unknown local part`. The
**Result** column shows the recipient status changes you will see in
**Console → Sends** and in [webhooks](/docs/webhooks).

<h2 id="sync">Synchronous Responses</h2>

These addresses respond immediately in the SMTP conversation, at the `RCPT TO` command.
This is how most email servers reject emails.

<Table columns="1.3fr 2fr 1fr 1.5fr">
<TableRow head>
<div>Address</div>
<div>Simulates</div>
<div>Response</div>
<div>Result</div>
</TableRow>
<TableRow>
<div><code>accept@</code></div>
<div>Successful delivery</div>
<div><code>250 2.0.0</code></div>
<div>accepted</div>
</TableRow>
<TableRow>
<div><code>busy@</code></div>
<div>Mailbox busy</div>
<div><code>450 4.2.1</code></div>
<div>deferred &rarr; failed</div>
</TableRow>
<TableRow>
<div><code>tempfail@</code></div>
<div>Temporary failure</div>
<div><code>451 4.3.0</code></div>
<div>deferred &rarr; failed</div>
</TableRow>
<TableRow>
<div><code>missing@</code></div>
<div>Mailbox does not exist</div>
<div><code>550 5.1.1</code></div>
<div>bounced, suppressed</div>
</TableRow>
<TableRow>
<div><code>disabled@</code></div>
<div>Mailbox disabled</div>
<div><code>550 5.1.2</code></div>
<div>bounced, suppressed</div>
</TableRow>
<TableRow>
<div><code>spam@</code></div>
<div>Rejected by a spam filter</div>
<div><code>550 5.7.1</code></div>
<div>bounced</div>
</TableRow>
</Table>

<p id="deferred">
Hyvor Relay retries deferred emails up to 7 times over about 31 hours (after 15 minutes, 1 hour,
2 hours, 4 hours, 8 hours, and 16 hours). Since the simulator always responds the same way, the
email is marked as <a href="/docs/webhooks#send-recipient-failed">failed</a> after the last attempt.
</p>

<h2 id="atdata">Responses After DATA</h2>

These addresses accept the recipient at the `RCPT TO` command, but reject the email
after its content is sent (after the `DATA` command). Some email servers reject emails
at this stage, for example, after scanning the content.

<Table columns="1.3fr 2fr 1fr 1.5fr">
<TableRow head>
<div>Address</div>
<div>Simulates</div>
<div>Response</div>
<div>Result</div>
</TableRow>
<TableRow>
<div><code>busy+atdata@</code></div>
<div>Mailbox busy</div>
<div><code>450 4.2.1</code></div>
<div>deferred &rarr; failed</div>
</TableRow>
<TableRow>
<div><code>tempfail+atdata@</code></div>
<div>Temporary failure</div>
<div><code>451 4.3.0</code></div>
<div>deferred &rarr; failed</div>
</TableRow>
<TableRow>
<div><code>missing+atdata@</code></div>
<div>Mailbox does not exist</div>
<div><code>550 5.1.1</code></div>
<div>bounced, suppressed</div>
</TableRow>
<TableRow>
<div><code>disabled+atdata@</code></div>
<div>Mailbox disabled</div>
<div><code>550 5.1.2</code></div>
<div>bounced, suppressed</div>
</TableRow>
<TableRow>
<div><code>spam+atdata@</code></div>
<div>Rejected by a spam filter</div>
<div><code>550 5.7.1</code></div>
<div>bounced</div>
</TableRow>
</Table>

Note that the `DATA` response applies to all recipients of the email on the simulator
domain. For example, if you send one email to both `accept@` and
`missing+atdata@`, both recipients will be bounced. Use a separate email for each
scenario.

<h2 id="async">Asynchronous Bounces & Complaints</h2>

These addresses accept the email, and a moment later, the simulator sends a bounce
([DSN](https://datatracker.ietf.org/doc/html/rfc3464)) or a complaint
([ARF](https://datatracker.ietf.org/doc/html/rfc5965)) back to Hyvor
Relay. This is how many email providers report bounces and spam complaints. The
**Response** column shows the status code in the bounce.

<Table columns="1.3fr 2fr 1fr 1.5fr">
<TableRow head>
<div>Address</div>
<div>Simulates</div>
<div>Response</div>
<div>Result</div>
</TableRow>
<TableRow>
<div><code>missing+async@</code></div>
<div>Mailbox does not exist</div>
<div><code>5.1.1</code></div>
<div>accepted &rarr; bounced, suppressed</div>
</TableRow>
<TableRow>
<div><code>disabled+async@</code></div>
<div>Mailbox disabled</div>
<div><code>5.1.2</code></div>
<div>accepted &rarr; bounced, suppressed</div>
</TableRow>
<TableRow>
<div><code>spam+async@</code></div>
<div>Rejected by a spam filter</div>
<div><code>5.7.1</code></div>
<div>accepted</div>
</TableRow>
<TableRow>
<div><code>complaint@</code></div>
<div>Recipient marks the email as spam</div>
<div>-</div>
<div>accepted &rarr; complained, suppressed</div>
</TableRow>
</Table>

Asynchronous bounces caused by spam filters (`5.7.x`) are recorded by Hyvor Relay,
but they do not change the recipient status. Therefore, `spam+async@` stays
`accepted`.

<h2 id="custom">Custom Responses</h2>

To get any SMTP response you want, send the email to
`custom+<hex>@simulator.relay.hyvor.com`, where `<hex>` is the
hex-encoded JSON of the following object:

```ts
type CustomResponse = {
    // SMTP status code (200-599)
    status: number;

    // text sent after the status code, as it is
    // include an enhanced status code here if you need one
    // ex: "5.7.1 bad reputation" -> "550 5.7.1 bad reputation"
    message?: string;

    // when to respond
    // "rcpt" (default): at the RCPT TO command
    // "data": after the DATA command (status must be 4xx or 5xx)
    at?: 'rcpt' | 'data';
}
```

For example, to get a `550 5.7.1 bad reputation` response:

```bash
HEX=$(printf '%s' '{"status":550,"message":"5.7.1 bad reputation"}' | xxd -p | tr -d '\n')
echo "custom+$HEX@simulator.relay.hyvor.com"
```

If the hex or JSON is invalid, `status` is not between 200 and 599, `at`
is not `rcpt` or `data`, or a 2xx status is used with
`"at": "data"`, the simulator responds with `501`.

<h2 id="suppressions">Suppressions</h2>

The simulator is treated like any other email server. When a recipient bounces with
`5.1.1`, `5.1.2`, `5.1.3`, or `5.5.0`, or complains,
the address is added to your project's suppression list (marked as suppressed in the tables
above). Any later email to that address is marked as
[suppressed](/docs/webhooks#send-recipient-suppressed) without being sent to the simulator.

To test the same address again, delete the suppression at
**Console → Suppressions** or using the
[Console API](/docs/api-console#delete-suppression).
