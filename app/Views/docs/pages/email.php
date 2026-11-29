<p>Care Core can email the few things a login needs. It is optional: without it everything still works, with links shown on screen instead.</p>

<h2>What is emailed</h2>
<div class="tablewrap"><table>
<thead><tr><th>Message</th><th>When</th><th>To</th></tr></thead>
<tbody>
<tr><td><strong>Invitation</strong></td><td>A login is created, or an administrator chooses New invitation.</td><td>The person the login is for. The link works once and lasts 7 days.</td></tr>
<tr><td><strong>Password link</strong></td><td>Someone uses <em>Forgotten your password?</em> on the sign-in page.</td><td>That address, only if it has a login that signs in with a password. The link works once and lasts 1 hour.</td></tr>
<tr><td><strong>Password changed</strong></td><td>A password is changed, from the account page or from a password link.</td><td>The owner of the login, so a change they did not make is noticed.</td></tr>
<tr><td><strong>Test message</strong></td><td>An administrator presses <em>Send me a test message</em>.</td><td>That administrator.</td></tr>
</tbody></table></div>
<p>Nothing else is emailed: no reminders, no newsletters, nothing about the people you support. See <a href="/docs/limits">What it does not do yet</a>.</p>

<h2>Switching it on</h2>
<p>Whoever hosts Care Core adds the mail server's details to the <code>.env</code> settings file (see <a href="/docs/install">Installing</a>). Use a mailbox on your own domain, made for this purpose, so that replies and limits are kept apart from anyone's personal mail.</p>
<div class="tablewrap"><table>
<thead><tr><th>Setting</th><th>Meaning</th></tr></thead>
<tbody>
<tr><td><code>SMTP_HOST</code></td><td>The mail server, for example <code>smtp.example.com</code>. Email is off while this is empty.</td></tr>
<tr><td><code>SMTP_PORT</code>, <code>SMTP_SECURE</code></td><td><code>465</code> with <code>ssl</code>, or <code>587</code> with <code>tls</code>.</td></tr>
<tr><td><code>SMTP_USER</code>, <code>SMTP_PASS</code></td><td>The mailbox's sign-in. Kept only in the settings file.</td></tr>
<tr><td><code>MAIL_FROM</code>, <code>MAIL_FROM_NAME</code></td><td>The address and name messages come from. The address defaults to <code>SMTP_USER</code>; the name to “Care Core”.</td></tr>
</tbody></table></div>
<p>Then test it from the server, which prints the mail server's answer:</p>
<pre><code>php scripts/test-email.php you@example.org</code></pre>
<p>or sign in as an administrator and press <strong>Send me a test message</strong> on Admin › Email.</p>
<div class="note"><strong>The demonstration never sends email.</strong> Its people are invented, so invitation links are shown on screen there whatever the settings say.</div>

<h2>Checking what was sent</h2>
<p>Admin › Email lists the newest 50 messages for your organisation: when, to whom, what kind, and whether the mail server accepted it. If it refused, the reason is shown. The message itself, and the link inside it, are never kept.</p>
<p><strong>Accepted is not the same as delivered.</strong> Care Core knows the mail server took the message. It cannot know whether it reached the inbox or went to junk. If people say messages are missing, ask them to look in junk, and ask whoever manages your domain to check its SPF, DKIM and DMARC records.</p>

<h2>If an email cannot be sent</h2>
<p>When the mail server refuses an invitation, Care Core shows the link on screen instead, so the administrator can pass it on and nobody is left waiting. A forgotten-password link that cannot be sent is recorded on Admin › Email; the person can ask again, or an administrator can choose New invitation.</p>

<h2>Limits that protect people</h2>
<ul>
<li>One address can ask for a password link 3 times an hour, and one place 10 times an hour. Beyond that nothing is sent, and the page says the same as always.</li>
<li>Asking for a link changes nothing. The current password keeps working until the link is used.</li>
<li>The page never says whether an address has a login.</li>
<li>Logins that sign in with Microsoft, logins still waiting for their invitation, and disabled logins are never sent a password link.</li>
</ul>
