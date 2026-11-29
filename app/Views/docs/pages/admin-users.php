<p><strong>Admin › Logins</strong> (administrators only) lists every login in your organisation and lets you create and disable them.</p>

<h2>The list</h2>
<p>For each login: the email address, the person it is linked to, the role and its status.</p>
<div class="tablewrap"><table>
<thead><tr><th>Status</th><th>Meaning</th></tr></thead>
<tbody>
<tr><td><strong>Invited</strong></td><td>Created, but the person has not yet chosen a password (or signed in with Microsoft).</td></tr>
<tr><td><strong>Active</strong></td><td>Can sign in, as long as the access end date (if any) has not passed.</td></tr>
<tr><td><strong>Disabled</strong></td><td>Cannot sign in. Set by an administrator, or by Entra when it removes someone.</td></tr>
</tbody></table></div>

<h2>Creating a login</h2>
<ol>
<li>Enter the <strong>email address</strong> (must be unique across Care Core).</li>
<li>Choose the <strong>role</strong>: administrator, manager or staff. See <a href="/docs/roles">Roles and permissions</a>.</li>
<li>Optionally choose the <strong>person</strong> it belongs to. A login linked to a person gets <em>My profile</em>, their own dashboard, and (for staff) automatic access ending when they leave. A login with no person has no profile page.</li>
<li>Choose <strong>Create</strong>.</li>
</ol>
<p>Where <a href="/docs/email">email</a> is switched on, Care Core emails the person an invitation and tells you it has. Otherwise it shows the <strong>invitation link once</strong> at the top of the next page for you to copy and send yourself. Either way the link is valid for 7 days and can be used once. See <a href="/docs/signing-in">Signing in</a>.</p>
<div class="note"><strong>When you start someone as staff</strong> you can tick “create a login” in the joiner form instead. That creates the login and sends or shows its invitation in the same way.</div>

<h2>New invitation: a forgotten password or a lost link</h2>
<p>Choose <strong>New invitation</strong> against any login that is not disabled. Care Core issues a fresh one-time link (emailed to the person where email is switched on, otherwise shown once; valid for 7 days) and returns the login to <em>invited</em>: <strong>the old password stops working immediately</strong>, and so does any session still open. Opening the link lets them choose a new password. Each use is written to the activity log.</p>
<p>Where email is switched on, people can deal with a forgotten password themselves from the sign-in page, without you. Keep <strong>New invitation</strong> for a lost first invitation, or when you want the old password to stop working straight away.</p>

<h2>Requiring two-step sign-in</h2>
<p>Under <strong>Admin › Sign-in security</strong> you can require two-step sign-in for administrators, for administrators and managers, or for everyone who signs in with a password. It applies to you too, straight away, so have your phone to hand. People who sign in with Microsoft follow your Microsoft settings, and the shared demonstration accounts are exempt. The change is recorded in the activity log.</p>

<h2>Reset two-step: a lost phone</h2>
<p>If someone has lost their phone and their recovery codes, choose <strong>Reset two-step</strong> against their login (shown only when it is on). It removes the second step; they sign in with their password and can set it up again from <strong>Your account</strong>. It is recorded in the activity log. Make sure you know who is asking: a reset is the way round the second step.</p>

<h2>Disabling a login</h2>
<p>Choose <strong>Disable</strong> against the login. It stops working at once. You cannot disable your own login. Disabling is recorded in the activity log. To restore access, create the login again or, for a returning member of staff, use <a href="/docs/joiners">Start new employment</a> (which removes the end date from the existing login).</p>

<h2>You usually do not need this page</h2>
<p>Logins are created and ended for you by the joiner and leaver processes, and by Entra provisioning. Use this page for people who are not staff (for example an external auditor you want to give a manager login) and for corrections.</p>
