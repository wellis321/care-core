<h2>Signing in with a password</h2>
<p>Go to the sign-in page, enter your email address and password. Passwords must be at least 10 characters and can be as long as you like (up to 200). Care Core does not impose arbitrary character-mix rules: a long passphrase is stronger than a short complicated password.</p>

<h3>Lock-out protection</h3>
<ul>
<li>After <strong>5 wrong attempts</strong> for the same email address, or <strong>20</strong> from the same network address, within 15 minutes, sign-in is paused for that email or address until the 15 minutes have passed.</li>
<li>The message is the same whether the email exists or not, so the form cannot be used to discover who has an account.</li>
<li>A successful sign-in clears the count for that email address.</li>
</ul>

<h2>Two-step sign-in</h2>
<p>For a login that uses a password, you can add a second step: a 6-digit code from an authenticator app on your phone (Microsoft Authenticator, Google Authenticator and similar). Open <strong>Your account</strong>, choose <strong>Set it up</strong>, type the setup key into your app, and enter the code it shows to prove it works. Care Core then gives you <strong>eight recovery codes</strong>, once. Keep them somewhere safe: each works once, in place of an app code, if you lose your phone.</p>
<ul>
<li>After your password is accepted, Care Core asks for a code. Until it is right, nothing is signed in.</li>
<li>An app code works once. Wrong codes count towards the same 15-minute limit as wrong passwords.</li>
<li>You can make new recovery codes, or switch it off, from your account page. Both need your password.</li>
<li>If you lose your phone <em>and</em> your codes, an administrator chooses <strong>Reset two-step</strong> against your login (Admin › Logins). The reset is recorded in the activity log. An administrator who is locked out can run <code>php scripts/reset-two-factor.php email</code> on the server.</li>
<li>An administrator can <strong>require</strong> it for administrators, for administrators and managers, or for everyone who signs in with a password, at <strong>Admin › Sign-in security</strong>. Someone it applies to is taken to set it up the next time they use Care Core, and cannot open anything else until they have.</li>
<li>It does not apply to <strong>Sign in with Microsoft</strong>: your Microsoft settings decide that. It cannot be used on the shared demonstration accounts.</li>
</ul>

<h2>Changing your password</h2>
<p>Click your email address at the top right to open <strong>Your account</strong>. Enter your current password and the new one twice. The new password must be at least 10 characters and different from the current one. Logins that sign in with Microsoft have no password to change.</p>

<h2>Forgotten your password</h2>
<p>Where email is switched on, the sign-in page has a <strong>Forgotten your password?</strong> link. Enter your email address and Care Core emails you a link to choose a new password. The link works once and lasts 1 hour. Your current password keeps working until you use the link, so nobody can lock you out by typing your address. Once you have chosen a new password, anywhere else you were signed in is signed out, and you get an email saying the password changed. The page gives the same answer whether or not the address has a login.</p>
<p>Where email is not switched on (and in the demonstration), ask an administrator to choose <strong>New invitation</strong> against your login (Admin › Logins). That stops your old password working at once and gives you a link to choose a new one.</p>

<h2>Invitations</h2>
<p>When an administrator creates a login, or someone is started with a login option ticked, Care Core generates a one-time <strong>invitation link</strong>. Where <a href="/docs/email">email</a> is switched on, it is emailed to the person. Otherwise (or if the mail server refuses the message) it is shown <strong>once</strong>, on screen, to whoever created it, to pass on. The link:</p>
<ul>
<li>is valid for <strong>7 days</strong>;</li>
<li>can be used <strong>once</strong>: opening it lets the person choose a password, after which it stops working;</li>
<li>is stored only as a hash, so it cannot be recovered. If it is lost, an administrator creates a new login or invitation.</li>
</ul>

<h2>Signing in with Microsoft</h2>
<p>If your organisation has set it up, a <strong>Sign in with Microsoft</strong> button appears. You are taken to Microsoft, sign in with your work account, and come back signed in. Care Core does not create accounts this way: you must already have a login (created by an administrator, by joining you as staff with a login, or by your organisation’s Entra provisioning). See <a href="/docs/entra-signin">Sign in with Microsoft</a>.</p>

<h2>Who can still sign in</h2>
<p>A login works only while all of these are true:</p>
<ol>
<li>its status is <strong>active</strong> (not <em>invited</em> and not <em>disabled</em>);</li>
<li>its <em>access ends on</em> date, if there is one, has not passed. For a leaver this is their last day, so they can use Care Core on that day and not after.</li>
</ol>
<p>This is checked on <strong>every request</strong>, not just when you sign in. Someone who is signed in when their access ends is signed out on their next click.</p>

<h2>Sessions and signing out</h2>
<p>The session cookie is private to your browser, not readable by scripts on the page, only sent over HTTPS on a live site, and not sent on requests started from other websites. It ends when you close the browser or choose <strong>Sign out</strong>. The session identifier is replaced every time you sign in.</p>

<h2>The demo</h2>
<p>The public demo is a sandbox with made-up data that resets every night. Its three accounts share the password <code>DemoPass2026!</code>:</p>
<div class="tablewrap"><table>
<thead><tr><th>Account</th><th>Role</th><th>Good for trying</th></tr></thead>
<tbody>
<tr><td><code>admin@demo.lochview.test</code></td><td>Administrator</td><td>Everything, including Admin, integrations and the staff record</td></tr>
<tr><td><code>manager@demo.lochview.test</code></td><td>Manager (and a line manager)</td><td>The approvals queue, starting, moving and ending staff</td></tr>
<tr><td><code>staff@demo.lochview.test</code></td><td>Staff</td><td>My profile, the photo and signature, the limited view</td></tr>
</tbody></table></div>
<p>Please do not enter real personal information in the demo.</p>
<p>Next: <a href="/docs/dashboard">The dashboard</a>.</p>
