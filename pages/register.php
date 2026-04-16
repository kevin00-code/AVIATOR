<?php
require_once '../includes/security.php';
startSecureSession();

if (!empty($_SESSION['user_id'])) {
    header('Location: dashboard.php'); exit;
}

trackVisit('register');
$errors = []; $old = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRF($_POST['csrf_token'] ?? '')) {
        $errors['general'] = 'Security validation failed. Refresh and try again.';
    } else {
        $old = [
            'username' => sanitizeString($_POST['username'] ?? '', 50),
            'email'    => sanitizeEmail($_POST['email'] ?? ''),
            'phone'    => sanitizePhone($_POST['phone'] ?? ''),
        ];
        $pw1 = $_POST['password'] ?? '';
        $pw2 = $_POST['confirm_password'] ?? '';

        if (empty($_POST['tos_agreed']))
            $errors['tos'] = 'You must accept the Terms of Service to register.';

        if (strlen($old['username']) < 3)
            $errors['username'] = 'Username must be at least 3 characters.';
        elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $old['username']))
            $errors['username'] = 'Only letters, numbers and underscores allowed.';

        if (!validateEmail($old['email']))
            $errors['email'] = 'Please enter a valid email address.';

        if (!validatePhone($old['phone']))
            $errors['phone'] = 'Please enter a valid phone number (e.g. +254712345678).';

        $pwErrors = validatePasswordStrength($pw1);
        if ($pwErrors) $errors['password'] = implode(', ', $pwErrors);

        if ($pw1 !== $pw2) $errors['confirm'] = 'Passwords do not match.';

        if (empty($errors)) {
            try {
                $db = getDB();
                $stmt = $db->prepare("SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1");
                $stmt->execute([$old['username'], $old['email']]);
                if ($stmt->fetch()) {
                    $errors['general'] = 'Username or email already registered.';
                } else {
                    $hash = hashPassword($pw1);
                    $db->prepare("INSERT INTO users (username,email,phone,password,role) VALUES (?,?,?,?,'user')")
                       ->execute([$old['username'], $old['email'], $old['phone'], $hash]);
                    header('Location: ../index.php?msg=registered'); exit;
                }
            } catch (Exception $e) {
                error_log($e->getMessage());
                $errors['general'] = 'Server error. Please try again.';
            }
        }
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <meta http-equiv="X-Frame-Options" content="DENY">
  <title>BET AVIATOR &mdash; Register</title>
  <meta name="robots" content="noindex, nofollow">
  <link rel="stylesheet" href="../assets/css/styles.css">
</head>
<body>
<div class="space-bg"></div>
<div class="stars" id="stars"></div>
<div class="grid-overlay"></div>
<div class="plane-container">
  <div class="plane p1">&#9992;</div><div class="plane p2">&#9992;</div>
  <div class="plane p3">&#9992;</div><div class="plane p4">&#9992;</div><div class="plane p5">&#9992;</div>
</div>

<!-- TERMS OF SERVICE MODAL -->
<div class="tos-overlay" id="tosOverlay">
 <div class="tos-box">
  <div class="tos-head">
   <div class="tos-head-title">&#128220; TERMS OF SERVICE</div>
   <button class="tos-close" onclick="closeTos()">&#10005; CLOSE</button>
  </div>
  <div class="tos-law-badge">
   <div class="tos-law-inner">
    <strong>Governing Law:</strong> These Terms constitute a binding legal agreement under the laws of the <strong>Republic of Kenya</strong>, including the <strong>Computer Misuse and Cybercrimes Act, 2018</strong>, the <strong>Data Protection Act, 2019</strong>, the <strong>Proceeds of Crime and Anti-Money Laundering Act, 2009</strong>, and the <strong>Betting, Lotteries and Gaming Act (Cap. 131)</strong>. Registration is unconditional acceptance.
   </div>
  </div>
  <div class="tos-body" id="tosBody">

   <div class="tos-sec">
    <div class="tos-h1">1. ACCEPTANCE &amp; LEGAL CAPACITY</div>
    <p class="tos-p">By accessing, registering for, or using BET AVIATOR (the &ldquo;Platform&rdquo;), you unconditionally and irrevocably agree to be bound by these Terms of Service (&ldquo;Terms&rdquo;) in their entirety. If you do not agree, you must immediately cease all use of the Platform and you may not register an account.</p>
    <p class="tos-p">You represent and warrant that: <strong>(a)</strong> you are at least <strong>18 years of age</strong>; <strong>(b)</strong> you possess full legal capacity under Kenyan law to enter binding contracts; <strong>(c)</strong> your use of the Platform does not violate any law applicable to you; <strong>(d)</strong> all information you provide is truthful, accurate, complete, and current; and <strong>(e)</strong> you are not subject to any court order, regulatory restriction, or self-exclusion that prohibits you from participating in gaming activities.</p>
    <p class="tos-p">BET AVIATOR reserves the right to amend these Terms at any time without prior notice. Your continued use of the Platform after any amendment constitutes your acceptance of the updated Terms.</p>
   </div>

   <div class="tos-sec">
    <div class="tos-h1">2. PERSONAL DATA &amp; PRIVACY</div>
    <p class="tos-p">In compliance with the <strong>Data Protection Act, 2019 (No. 24 of 2019)</strong>, BET AVIATOR collects and processes personal data that is necessary for the lawful operation of the Platform. This includes registration details, account activity, transaction records, security event logs, and device information. All data is processed on the lawful bases of contractual necessity and legitimate interest in fraud prevention and Platform security.</p>
    <p class="tos-p">Your password is never stored in a recoverable form. All financial and account records are retained for a minimum of <strong>seven (7) years</strong> in accordance with Kenyan financial regulations. Your data will not be sold or shared with third parties except as required by law, to facilitate payment processing through our authorised payment providers, or in compliance with a lawful order from a Kenyan court or regulatory authority.</p>
    <p class="tos-p">Under the Data Protection Act, 2019 you have the right to access, correct, restrict, or request deletion of your personal data by contacting BET AVIATOR through the Platform&rsquo;s support channel, subject to applicable legal retention obligations. You also have the right to lodge a complaint with the <strong>Office of the Data Protection Commissioner (ODPC)</strong>.</p>
   </div>

   <div class="tos-sec">
    <div class="tos-h1">3. CYBERCRIME PROHIBITIONS &amp; CRIMINAL LIABILITY</div>
    <p class="tos-p">The <strong>Computer Misuse and Cybercrimes Act, 2018 (CMCA)</strong> applies in full to all conduct involving this Platform. The following acts are criminal offences under Kenyan law and are absolutely prohibited:</p>
    <ul class="tos-ul">
     <li><strong>Unauthorised Access</strong> &mdash; Accessing any part of the Platform, its systems, or any other user&rsquo;s account without express permission. Penalty: fine up to <strong>KES 5,000,000</strong> and/or imprisonment up to <strong>3 years</strong>.</li>
     <li><strong>System Interference</strong> &mdash; Any act that disrupts, degrades, or impairs the operation or availability of the Platform. Penalty: fine up to <strong>KES 10,000,000</strong> and/or imprisonment up to <strong>10 years</strong>.</li>
     <li><strong>Unauthorised Interception</strong> &mdash; Capturing, redirecting, or monitoring any data communications involving the Platform without authorisation.</li>
     <li><strong>Data Interference</strong> &mdash; Altering, deleting, corrupting, or destroying any data belonging to the Platform or its users.</li>
     <li><strong>Introduction of Malicious Software</strong> &mdash; Deploying any harmful or disruptive code against the Platform in any form.</li>
     <li><strong>Cyber Fraud</strong> &mdash; Any deceptive conduct intended to obtain financial benefit from or through the Platform, including false transaction claims, chargeback abuse, or manipulation of game outcomes. Penalty: fine up to <strong>KES 5,000,000</strong> and/or imprisonment up to <strong>2 years</strong>.</li>
     <li><strong>Identity Fraud</strong> &mdash; Creating false profiles, impersonating any person, or providing false registration information.</li>
     <li><strong>Cyber Harassment</strong> &mdash; Harassing, intimidating, or threatening other users or Platform personnel through or in connection with the Platform.</li>
    </ul>
    <p class="tos-p">BET AVIATOR operates continuous monitoring of Platform activity. All suspected criminal conduct will be reported without notice to the <strong>Kenya Police Service</strong> and all relevant regulatory authorities. Comprehensive digital records including access logs, transaction histories, and account activity will be preserved and provided to law enforcement upon lawful request.</p>
   </div>

   <div class="tos-sec">
    <div class="tos-h1">4. GAME RULES &amp; RESPONSIBLE GAMING</div>
    <p class="tos-p">BET AVIATOR is a real-money gaming platform. By registering you acknowledge and irrevocably accept the following:</p>
    <ul class="tos-ul">
     <li>You participate entirely of your own free will and accept complete personal responsibility for all financial outcomes.</li>
     <li>Gaming involves inherent and substantial financial risk. You may lose all funds you deposit. BET AVIATOR accepts zero liability for any gaming losses you incur.</li>
     <li>Game outcomes are generated by the Platform&rsquo;s internal system. BET AVIATOR makes no guarantee of any winnings, minimum returns, or specific outcomes at any time.</li>
     <li>BET AVIATOR holds the absolute right to void, reverse, or cancel any game round at its sole discretion where technical irregularities, system errors, or suspected manipulation are identified.</li>
     <li>Any winnings obtained through exploitation of system errors, unintended Platform behaviour, or any form of technical manipulation are void, will be forfeited, and the account suspended pending referral to regulators.</li>
     <li>Gaming can be addictive. You commit to gaming responsibly and within your personal financial means. If you believe you have a problem, cease play immediately and seek assistance.</li>
     <li>BET AVIATOR&rsquo;s determination on all game outcome matters is final. As an unlicensed platform, no mandatory regulatory review applies. See Section 17 for full platform status disclosure.</li>
    </ul>
   </div>

   <div class="tos-sec">
    <div class="tos-h1">5. DEPOSITS, WITHDRAWALS &amp; PAYMENT PROCESSING</div>
    <p class="tos-p">BET AVIATOR accepts deposits and processes withdrawals through <strong>Safaricom M-Pesa</strong>. By using the Platform&rsquo;s financial features, you agree to all of the following:</p>
    <div class="tos-h2">5.1 Deposits</div>
    <ul class="tos-ul">
     <li>The mobile money account you use must be your own, personally registered in your name. Use of third-party accounts is strictly prohibited.</li>
     <li>Deposit limits apply as displayed on the deposit screen and may be changed at BET AVIATOR&rsquo;s sole discretion at any time.</li>
     <li>BET AVIATOR is not responsible for any delays, failures, or errors caused by Safaricom M-Pesa or their network and systems.</li>
     <li>Unresolved deposit discrepancies must be reported promptly via the support channel with supporting proof of transaction.</li>
    </ul>
    <div class="tos-h2">5.2 Withdrawals</div>
    <ul class="tos-ul">
     <li>Withdrawals are processed exclusively to the mobile money account registered on your BET AVIATOR profile. No transfers to third-party accounts are permitted under any circumstances.</li>
     <li>A platform service fee applies to withdrawals beyond your complimentary allowance, as displayed in your wallet before confirmation. Fees are automatically deducted prior to processing.</li>
     <li>BET AVIATOR reserves the right to delay, suspend, or decline any withdrawal pending identity verification, compliance review, or fraud investigation, without prior notice.</li>
     <li>Withdrawals linked to suspected fraudulent activity, money laundering, or policy violations will be frozen and reported to the <strong>Financial Reporting Centre (FRC)</strong> under the <strong>Proceeds of Crime and Anti-Money Laundering Act, 2009 (POCAMLA)</strong>. Frozen funds may be permanently forfeited.</li>
    </ul>
    <div class="tos-h2">5.3 Disputes &amp; Chargebacks</div>
    <ul class="tos-ul">
     <li>Any disputed, reversed, or fraudulently initiated mobile money transaction will result in immediate account suspension and recovery of any funds that were credited as a result.</li>
     <li>All transaction records are permanently retained and may be submitted as evidence in any legal, regulatory, or arbitration proceeding.</li>
     <li>Fraudulent transaction claims constitute cyber fraud under the CMCA and will be prosecuted to the full extent of the law.</li>
    </ul>
   </div>

   <div class="tos-sec">
    <div class="tos-h1">6. ACCOUNT SECURITY &amp; USER OBLIGATIONS</div>
    <p class="tos-p">You bear sole and absolute responsibility for all activity that occurs under your account credentials. You agree to:</p>
    <ul class="tos-ul">
     <li>Maintain a strong, unique password that is not reused on any other service or shared with any other person.</li>
     <li>Never disclose your login credentials to any third party, including any person claiming to represent BET AVIATOR. Our staff will never ask for your password.</li>
     <li>Log out immediately after each session on any shared or public device.</li>
     <li>Notify BET AVIATOR immediately of any suspected unauthorised access to your account via the support channel.</li>
     <li>Not use automated tools, scripts, or any non-human method to interact with the Platform.</li>
     <li>Not attempt to bypass, defeat, or interfere with any access control, authentication, or security measure on the Platform.</li>
    </ul>
    <p class="tos-p">BET AVIATOR employs automated security systems that continuously monitor all Platform activity. Accounts displaying abnormal or suspicious patterns may be suspended immediately and without prior notice pending investigation. BET AVIATOR accepts no liability for losses arising from your failure to maintain adequate account security.</p>
   </div>

   <div class="tos-sec">
    <div class="tos-h1">7. PROHIBITED CONDUCT</div>
    <p class="tos-p">The following conduct is absolutely prohibited and will result in immediate permanent account termination, forfeiture of all account balances, and referral to law enforcement and regulatory authorities:</p>
    <ul class="tos-ul">
     <li>Registering more than one account per individual. All duplicate accounts will be merged or permanently suspended and any associated balances forfeited.</li>
     <li>Colluding with other users, third parties, or external systems to influence, predict, or manipulate game outcomes.</li>
     <li>Using false identities, misrepresented locations, or anonymisation tools to circumvent Platform restrictions or policies.</li>
     <li>Exploiting, concealing, or profiting from any technical error, system malfunction, or unintended Platform behaviour.</li>
     <li>Conducting any form of unauthorised technical attack against the Platform, its infrastructure, its data, or its users.</li>
     <li>Reproducing, copying, scraping, harvesting, or distributing any part of the Platform&rsquo;s content, data, or software without prior written authorisation.</li>
     <li>Using the Platform for money laundering, terrorist financing, fraud, or any activity prohibited under Kenyan or international law.</li>
     <li>Impersonating BET AVIATOR, its administrators, staff, support agents, or any other user.</li>
     <li>Attempting to reverse-engineer, decompile, modify, or create derivative works from any component of the Platform.</li>
     <li>Harassing, threatening, or engaging in abusive conduct toward any other user or Platform personnel.</li>
    </ul>
   </div>

   <div class="tos-sec">
    <div class="tos-h1">8. ANTI-MONEY LAUNDERING &amp; IDENTITY VERIFICATION</div>
    <p class="tos-p">BET AVIATOR is committed to full compliance with the <strong>Proceeds of Crime and Anti-Money Laundering Act, 2009 (POCAMLA)</strong> and the directives of the <strong>Financial Reporting Centre (FRC)</strong>. You agree that:</p>
    <ul class="tos-ul">
     <li>All funds deposited originate exclusively from lawful sources.</li>
     <li>BET AVIATOR may request identity verification documentation at any time without prior notice. Failure or refusal to comply will result in account suspension.</li>
     <li>Transactions that trigger internal compliance thresholds will be reported to the FRC as Suspicious Transaction Reports (STRs). You will not be notified when such a report is made.</li>
     <li>Politically Exposed Persons (PEPs) must declare their status at the time of registration. Failure to do so is grounds for immediate account termination and referral to the relevant authority.</li>
     <li>BET AVIATOR cooperates fully with the <strong>Asset Recovery Agency (ARA)</strong>, the FRC, and all other law enforcement and regulatory bodies in Kenya.</li>
    </ul>
   </div>

   <div class="tos-sec">
    <div class="tos-h1">9. INTELLECTUAL PROPERTY</div>
    <p class="tos-p">All content, software, interface designs, graphics, logos, trademarks, and data comprising or displayed on the Platform are the exclusive proprietary property of BET AVIATOR, protected under the <strong>Copyright Act (Cap. 130, Laws of Kenya)</strong> and applicable intellectual property law. You are granted a limited, personal, non-exclusive, non-transferable, revocable licence to access and use the Platform solely for lawful personal gaming purposes. Any reproduction, distribution, modification, or commercial use of any Platform content without prior written authorisation from BET AVIATOR is strictly prohibited and will be pursued under applicable law.</p>
   </div>

   <div class="tos-sec">
    <div class="tos-h1">10. ACCOUNT SUSPENSION &amp; TERMINATION</div>
    <p class="tos-p">BET AVIATOR holds the absolute and unconditional right to suspend, restrict, or permanently terminate any account at any time, with or without prior notice, including but not limited to the following grounds:</p>
    <ul class="tos-ul">
     <li>Violation of any provision of these Terms.</li>
     <li>Detection of fraudulent, deceptive, suspicious, or otherwise high-risk account activity.</li>
     <li>Receipt of a lawful instruction from a Kenyan court, regulatory authority, or law enforcement agency.</li>
     <li>Discovery that any registration information provided is false, inaccurate, or misleading.</li>
     <li>Account inactivity exceeding twelve (12) consecutive months.</li>
     <li>Any conduct that, in BET AVIATOR&rsquo;s sole judgement, poses a risk to the Platform, its users, its operations, or its reputation.</li>
    </ul>
    <p class="tos-p">Upon termination, all account balances are subject to the No Refunds policy in Section 17.5. BET AVIATOR makes no guarantee of balance return under any circumstances. <strong>Any balance associated with prohibited conduct, fraud, or policy violations will be permanently forfeited with no right of recourse.</strong> BET AVIATOR accepts no liability for any loss arising from account suspension or termination.</p>
   </div>

   <div class="tos-sec">
    <div class="tos-h1">11. LIMITATION OF LIABILITY &amp; INDEMNIFICATION</div>
    <p class="tos-p">To the fullest extent permitted by Kenyan law, BET AVIATOR, its owners, directors, employees, agents, and affiliates shall bear no liability whatsoever for any direct, indirect, incidental, special, punitive, or consequential loss or damage of any nature arising from or in connection with: gaming losses of any kind; Platform downtime or technical unavailability; payment processing delays or failures by Safaricom M-Pesa or any other provider; security incidents resulting from your own negligence or breach of these Terms; or any Force Majeure event beyond the reasonable control of BET AVIATOR.</p>
    <p class="tos-p">You agree to <strong>fully indemnify, defend, and hold harmless</strong> BET AVIATOR and all its personnel from and against any and all claims, liabilities, losses, damages, legal costs, and expenses arising from your violation of these Terms, your use or misuse of the Platform, or your infringement of any right of any third party.</p>
   </div>

   <div class="tos-sec">
    <div class="tos-h1">12. PLATFORM AVAILABILITY &amp; CHANGES</div>
    <p class="tos-p">BET AVIATOR provides the Platform on an &ldquo;as available&rdquo; basis and makes no warranty that the Platform will be uninterrupted, error-free, or continuously secure. The Platform may be modified, suspended, or permanently discontinued at any time without notice. BET AVIATOR accepts no liability for losses arising from Platform unavailability, scheduled or unscheduled maintenance, or permanent closure. <strong>In the event of permanent closure, all account balances are subject to the No Refunds policy detailed in Section 17.5. No balance refunds are guaranteed under any circumstances.</strong></p>
   </div>

   <div class="tos-sec">
    <div class="tos-h1">13. PROTECTION OF MINORS</div>
    <p class="tos-p">The Platform is <strong>strictly and absolutely prohibited</strong> for any person under 18 years of age. BET AVIATOR employs age verification measures and actively investigates suspected underage use. Where a user is confirmed or reasonably suspected to be under 18: their account will be immediately and permanently terminated; all associated funds will be forfeited; and the matter will be reported to the <strong>National Council for Children&rsquo;s Services (NCCS)</strong> and, where identifiable, to the child&rsquo;s parent or legal guardian. Any adult who knowingly enables or facilitates a minor&rsquo;s access to the Platform may be reported to law enforcement.</p>
   </div>

   <div class="tos-sec">
    <div class="tos-h1">14. COOKIES &amp; SESSION MANAGEMENT</div>
    <p class="tos-p">BET AVIATOR uses technically necessary cookies and server-side session management solely for the purpose of maintaining authenticated user sessions and ensuring the security and integrity of your use of the Platform. No third-party advertising, tracking, or analytics cookies are used. No personal data is transferred to any advertising network or data broker. Disabling cookies in your browser will prevent you from accessing authenticated areas of the Platform.</p>
   </div>

   <div class="tos-sec">
    <div class="tos-h1">15. DISPUTE RESOLUTION &amp; GOVERNING LAW</div>
    <p class="tos-p">These Terms are exclusively governed by and construed under the laws of the <strong>Republic of Kenya</strong>. Any dispute arising from or in connection with these Terms or your use of the Platform must first be submitted to good-faith negotiation. If not resolved within <strong>30 days</strong>, the dispute shall be referred to binding arbitration under the rules of the <strong>Nairobi Centre for International Arbitration (NCIA)</strong>, with proceedings conducted in Nairobi, Kenya, in the English language. For matters proceeding to litigation, you irrevocably submit to the exclusive jurisdiction of the <strong>High Court of Kenya</strong>.</p>
    <p class="tos-p"><strong>BET AVIATOR&rsquo;s determination on all matters relating to game outcomes, account status, balance eligibility, and interpretation of these Terms is final and binding, subject only to mandatory arbitration as provided above.</strong></p>
   </div>

   <div class="tos-sec">
    <div class="tos-h1">16. CONTACT &amp; REGULATORY INFORMATION</div>
    <ul class="tos-ul">
     <li><strong>Platform:</strong> BET AVIATOR &mdash; Republic of Kenya</li>
     <li><strong>Support &amp; Data Requests:</strong> Available exclusively through the in-Platform support channel</li>
     <li><strong>Data Protection Authority:</strong> Office of the Data Protection Commissioner (ODPC), Nairobi, Kenya</li>
     <li><strong>Gaming Regulator:</strong> Betting Control and Licensing Board (BCLB), Kenya &mdash; <em>Note: BET AVIATOR is NOT currently licensed by BCLB. See Section 17.1.</em></li>
     <li><strong>Financial Intelligence Unit:</strong> Financial Reporting Centre (FRC), Kenya</li>
     <li><strong>Cybercrime &amp; Law Enforcement:</strong> Kenya Police Service &mdash; Cybercrime Unit, Nairobi</li>
    </ul>
    <p class="tos-p" style="margin-top:14px;padding:12px 14px;background:rgba(232,25,44,.06);border:1px solid rgba(232,25,44,.25);border-radius:8px;line-height:1.9">By clicking <strong>&ldquo;I ACCEPT THESE TERMS&rdquo;</strong> below, you confirm that you have read and fully understood all 17 sections of these Terms; that you are 18 years of age or older; that you accept all provisions as legally binding upon you; and that you consent to the collection and processing of your personal data as described in Section 2.</p>
   </div>

   <!-- SECTION 17: DISCLAIMER (UNLICENSED OPERATION) -->
<div class="tos-sec" style="border-left:3px solid var(--red);background:rgba(232,25,44,0.05);">
 <div class="tos-h1">17. PLATFORM STATUS DISCLAIMER</div>
 <p class="tos-p"><strong>ACKNOWLEDGMENT OF RISK:</strong> BET AVIATOR operates as a private gaming platform <strong>without an active license</strong> from the Betting Control and Licensing Board (BCLB). Users acknowledge that:</p>
 <ul class="tos-ul">
  <li>The platform is NOT licensed, regulated, or supervised by BCLB or any Kenyan regulatory authority</li>
  <li>No government oversight or consumer protection guarantees apply</li>
  <li>No responsible gambling tools (deposit limits, self-exclusion) are provided</li>
  <li>No data breach notifications are guaranteed</li>
  <li>No refunds will be issued for any reason</li>
  <li>Game probability (RTP) is not guaranteed or disclosed</li>
  <li><strong>YOU PARTICIPATE ENTIRELY AT YOUR OWN RISK</strong></li>
 </ul>
 <p class="tos-p">By using this platform, you assume all financial, legal, and personal risks associated with participating in an unlicensed gaming operation.</p>
</div>

  </div><!-- /tos-body -->
  <div class="tos-foot">
   <div class="tos-note">&#128220; Scroll to read all 17 sections before accepting</div>
   <button class="tos-accept" onclick="acceptTos()">&#10003; I ACCEPT THESE TERMS</button>
  </div>
 </div>
</div>

<div class="auth-wrap">
 <div class="auth-card wide">
  <div class="auth-logo">
   <span class="ico">&#9992;</span>
   <div class="title">BET AVIATOR</div>
   <div class="sub">Create Account</div>
  </div>

  <?php if (!empty($errors['general'])): ?>
  <div class="alert alert-error">&#9888; <?= htmlspecialchars($errors['general']) ?></div>
  <?php endif; ?>

  <form method="POST" id="regForm" novalidate>
   <?= csrfField() ?>

   <div class="form-group">
    <label class="form-label" for="username">Username</label>
    <div class="input-wrap">
     <span class="input-ico">&#128100;</span>
     <input class="form-input <?= isset($errors['username']) ? 'bad' : '' ?>"
      type="text" id="username" name="username"
      placeholder="Choose a username (letters, numbers, _)"
      maxlength="50" value="<?= htmlspecialchars($old['username'] ?? '') ?>" required>
    </div>
    <div class="field-err <?= isset($errors['username']) ? 'show' : '' ?>" id="errUser">
     <?= htmlspecialchars($errors['username'] ?? '') ?>
    </div>
   </div>

   <div class="form-group">
    <label class="form-label" for="email">Email Address</label>
    <div class="input-wrap">
     <span class="input-ico">&#128231;</span>
     <input class="form-input <?= isset($errors['email']) ? 'bad' : '' ?>"
      type="email" id="email" name="email"
      placeholder="your@email.com" maxlength="100"
      value="<?= htmlspecialchars($old['email'] ?? '') ?>" required>
    </div>
    <div class="field-err <?= isset($errors['email']) ? 'show' : '' ?>" id="errEmail">
     <?= htmlspecialchars($errors['email'] ?? '') ?>
    </div>
   </div>

   <div class="form-group">
    <label class="form-label" for="phone">Phone Number</label>
    <div class="input-wrap">
     <span class="input-ico">&#128241;</span>
     <input class="form-input <?= isset($errors['phone']) ? 'bad' : '' ?>"
      type="tel" id="phone" name="phone"
      placeholder="+254 7XX XXX XXX" maxlength="15"
      value="<?= htmlspecialchars($old['phone'] ?? '') ?>" required>
    </div>
    <div class="field-err <?= isset($errors['phone']) ? 'show' : '' ?>" id="errPhone">
     <?= htmlspecialchars($errors['phone'] ?? '') ?>
    </div>
   </div>

   <div class="form-group">
    <label class="form-label" for="password">Password</label>
    <div class="input-wrap">
     <span class="input-ico">&#128274;</span>
     <input class="form-input <?= isset($errors['password']) ? 'bad' : '' ?>"
      type="password" id="password" name="password"
      placeholder="Min 8 chars, uppercase, number, symbol"
      maxlength="100" required>
     <button class="eye-btn" type="button" id="eye1">&#128065;</button>
    </div>
    <div class="pw-strength">
     <div class="pw-bar" id="b1"></div><div class="pw-bar" id="b2"></div>
     <div class="pw-bar" id="b3"></div><div class="pw-bar" id="b4"></div>
     <span class="pw-label" id="pwLabel">&mdash;</span>
    </div>
    <div class="field-err <?= isset($errors['password']) ? 'show' : '' ?>" id="errPw">
     <?= htmlspecialchars($errors['password'] ?? '') ?>
    </div>
   </div>

   <div class="form-group">
    <label class="form-label" for="confirm_password">Confirm Password</label>
    <div class="input-wrap">
     <span class="input-ico">&#128272;</span>
     <input class="form-input <?= isset($errors['confirm']) ? 'bad' : '' ?>"
      type="password" id="confirm_password" name="confirm_password"
      placeholder="Repeat your password" maxlength="100" required>
     <button class="eye-btn" type="button" id="eye2">&#128065;</button>
    </div>
    <div class="field-err <?= isset($errors['confirm']) ? 'show' : '' ?>" id="errConfirm">
     <?= htmlspecialchars($errors['confirm'] ?? '') ?>
    </div>
   </div>

   <!-- TERMS CHECKBOX -->
   <label class="tos-row <?= isset($errors['tos']) ? 'err' : '' ?>" id="tosRow" for="tosCheckbox">
    <input type="checkbox" name="tos_agreed" id="tosCheckbox" value="1" <?= !empty($_POST['tos_agreed']) ? 'checked' : '' ?>>
    <span class="tos-row-lbl">
     I have read and agree to the <a href="#" onclick="openTos(event)">Terms of Service</a> of BET AVIATOR.
     I confirm I am 18 years of age or older.
    </span>
   </label>
   <?php if (isset($errors['tos'])): ?>
   <div class="field-err show" style="margin-top:-10px;margin-bottom:14px">&#9888; <?= htmlspecialchars($errors['tos']) ?></div>
   <?php endif; ?>

   <button class="btn btn-primary" type="submit" id="regBtn">
    <span id="regTxt">&#128747; CREATE ACCOUNT</span>
   </button>
  </form>

  <div class="auth-footer">
   Already have an account? <a href="../index.php">Sign In &rarr;</a>
  </div>
 </div>
</div>

<script>
 const sc=document.getElementById('stars');
 for(let i=0;i<110;i++){const s=document.createElement('div');s.className='star';const sz=Math.random()*2.4+.4;s.style.cssText=`width:${sz}px;height:${sz}px;left:${Math.random()*100}%;top:${Math.random()*100}%;--d:${Math.random()*4+2}s;--dl:-${Math.random()*4}s`;sc.appendChild(s);}

 [['eye1','password'],['eye2','confirm_password']].forEach(([btn,id])=>{
  let o=false;
  document.getElementById(btn).addEventListener('click',()=>{o=!o;document.getElementById(id).type=o?'text':'password';document.getElementById(btn).textContent=o?'&#128584;':'&#128065;';});
 });

 document.getElementById('password').addEventListener('input',function(){
  const v=this.value,bars=['b1','b2','b3','b4'];let score=0;
  if(v.length>=8)score++;if(/[A-Z]/.test(v))score++;if(/[0-9]/.test(v))score++;if(/[^a-zA-Z0-9]/.test(v))score++;
  bars.forEach((id,i)=>{const el=document.getElementById(id);el.className='pw-bar';if(v&&i<score)el.classList.add(score<=1?'weak':score<=2?'med':'strong');});
  const lbl=document.getElementById('pwLabel');
  lbl.textContent=v?(score<=1?'WEAK':score<=2?'MEDIUM':score<=3?'GOOD':'STRONG'):'—';
  lbl.style.color=score<=1?'var(--red)':score<=2?'var(--gold)':'var(--green)';
 });

 document.getElementById('confirm_password').addEventListener('input',function(){
  const err=document.getElementById('errConfirm');
  if(this.value&&this.value!==document.getElementById('password').value){err.textContent='Passwords do not match';err.classList.add('show');this.classList.add('bad');}
  else{err.classList.remove('show');this.classList.remove('bad');}
 });

 document.getElementById('regForm').addEventListener('submit',function(e){
  if(!document.getElementById('tosCheckbox').checked){
   e.preventDefault();
   const row=document.getElementById('tosRow');
   row.classList.add('err');
   row.scrollIntoView({behavior:'smooth',block:'center'});
   return;
  }
  document.getElementById('regTxt').innerHTML='<span class="spinner"></span> CREATING...';
  document.getElementById('regBtn').disabled=true;
 });

 document.getElementById('tosCheckbox').addEventListener('change',function(){
  if(this.checked) document.getElementById('tosRow').classList.remove('err');
 });

 function openTos(e){if(e)e.preventDefault();document.getElementById('tosOverlay').classList.add('show');document.body.style.overflow='hidden';}
 function closeTos(){document.getElementById('tosOverlay').classList.remove('show');document.body.style.overflow='';}
 function acceptTos(){document.getElementById('tosCheckbox').checked=true;document.getElementById('tosRow').classList.remove('err');closeTos();document.getElementById('tosRow').scrollIntoView({behavior:'smooth',block:'center'});}
 document.getElementById('tosOverlay').addEventListener('click',function(e){if(e.target===this)closeTos();});
</script>
</body>
</html>