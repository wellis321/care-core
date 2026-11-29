<?php use App\Core\Config; ?>
<div class="prose">
<p class="eyebrow">Privacy</p>
<h1>How Care Core handles information</h1>
<?php if (Config::demo()): ?>
<p>This is the public demonstration. Every name and record in it is invented and it is rebuilt every night: never enter anything real in it.</p>
<?php else: ?>
<p>This is your organisation&rsquo;s own Care Core. Your organisation decides what goes into it and is the <strong>data controller</strong>. Where we host it, we act for your organisation under its agreement with Find Care Scotland.</p>
<?php endif; ?>

<h2>What it holds</h2>
<ul>
<li><strong>Staff:</strong> names, date of birth, sex, contact details and address; job, employment history, hours and contract terms; pay details, including National Insurance and bank details; emergency contact; photo and signature; visa, apprenticeship, transfer and working-time details where entered; registrations, supervisions, appraisals and learning; leave and absence, including sickness and the reason given; documents added to the staff record, such as identity, right to work and qualifications.</li>
<li><strong>People who receive care:</strong> names, date of birth, sex, NHS or CHI number, contact details, address and GP practice; support dates, needs, contacts and key workers; notes. Some of this is health and care information, which is special category data.</li>
<li><strong>Job applicants:</strong> what they send through a careers page (name, contact details, anything they write), date of birth where entered, interviews and decisions.</li>
<li><strong>Referrals:</strong> the person referred, date of birth, NHS or CHI number, who referred them, the reason, needs, risks and what matters to them, and the decision.</li>
<li><strong>Logins:</strong> work email, role, when the person last signed in, a one-way hash of any password, the two-step sign-in secret (sealed) and hashes of recovery codes, or the identifier of a Microsoft account.</li>
<li><strong>A record of activity:</strong> who did what and when. For sensitive fields it names the field, never the value.</li>
<li><strong>A record of email:</strong> who was sent what kind of message, when, and whether the mail server accepted it. Never the message or the link in it.</li>
<li><strong>To protect sign-in:</strong> after a wrong password, the email address used and the network address, cleared after a day. The company hosting the service also keeps its ordinary server logs of requests.</li>
</ul>

<h2>What it does not do</h2>
<p>No advertising or analytics tools, no tracking of which pages you look at, and no third-party scripts. Fonts and images are served from this site. It never emails anything about the people you support.</p>

<h2>Cookies</h2>
<p>One cookie, <code>carecore</code>, keeps you signed in. The site needs it to work, and your browser removes it when you close the browser.</p>

<h2>Who sees it</h2>
<p>Signed-in people in the same organisation, as far as their role allows: care information is for managers and administrators only, and one organisation can never see another&rsquo;s records. Staff see their own details. If your organisation uses careers pages, an applicant sees only the public vacancy and their own interview invitation.</p>

<h2>Where it goes</h2>
<p>Only where your organisation sends it. Other products or systems your administrator connects can read what their key or sign-in allows, and receive notices of changes that carry identifiers and dates only. If Microsoft sign-in is switched on, Microsoft confirms who is signing in. Email (invitations, password links and password notices) goes through the mail service of whoever runs the installation; for the one we host, that is our own mailbox with our hosting company.</p>

<h2>How it is protected</h2>
<p>See <a href="/security">Security and privacy</a>.</p>

<h2>How long it is kept</h2>
<p>Care Core keeps history and never deletes a person by itself. It can list leavers who are past a number of years your organisation sets, for your organisation to act on. Agree how long records are kept before putting real ones in.</p>
<p><strong>Backups</strong> hold everything. In the installation we host, the records and files are backed up every night; the last 14 backups stay on the server, and locked (encrypted) copies are kept on the server for three weeks and away from it for up to 90 days. So information deleted at the end of an agreement leaves the backups once those periods have passed. Anyone running Care Core themselves must arrange and protect their own backups.</p>

<h2>Your rights</h2>
<p>Ask your organisation first: it decides what is held. It can download everything Care Core holds about one person as a single file. You can also <a href="https://findcarescotland.com/contact">contact us</a> or email <a href="mailto:hello@findcarescotland.com">hello@findcarescotland.com</a>, and we will pass your request on or deal with it.</p>
</div>
