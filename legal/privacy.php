<?php require_once __DIR__ . '/../partials/schema.php'; ?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <!-- SEO Meta Tags -->
    <meta name="description" content="Read the Argo Books Privacy Policy. Learn how we collect, use, and protect your personal data when using our website and software.">
    <meta name="keywords" content="argo books privacy policy, data protection, personal data, privacy">

    <!-- Open Graph Meta Tags -->
    <meta property="og:title" content="Privacy Policy - Argo Books">
    <meta property="og:description" content="Read the Argo Books Privacy Policy. Learn how we collect, use, and protect your personal data.">
    <meta property="og:url" content="https://argorobots.com/legal/privacy.php">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Argo Books">
    <meta property="og:locale" content="en_CA">

    <!-- Twitter Meta Tags -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Privacy Policy - Argo Books">
    <meta name="twitter:description" content="Read the Argo Books Privacy Policy. Learn how we collect, use, and protect your personal data.">
    <meta property="og:image" content="https://argorobots.com/resources/images/og/og-home.png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:image" content="https://argorobots.com/resources/images/og/og-home.png">

    <!-- Canonical URL -->
    <link rel="canonical" href="https://argorobots.com/legal/privacy.php">

    <!-- Breadcrumb Schema -->
    <script type="application/ld+json"><?= argo_breadcrumb_schema(["Home" => "/", "Privacy Policy" => "/legal/privacy.php"]) ?></script>

    <link rel="shortcut icon" type="image/x-icon" href="../resources/images/argo-logo/argo-icon.ico">
    <title>Privacy Policy - Argo Books</title>

    <script src="../resources/scripts/main.js"></script>

    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="../resources/styles/button.css">
    <link rel="stylesheet" href="../resources/styles/custom-colors.css">
    <link rel="stylesheet" href="../resources/styles/link.css">
    <link rel="stylesheet" href="../resources/header/style.css">
    <link rel="stylesheet" href="../resources/header/dark.css">
    <link rel="stylesheet" href="../resources/footer/style.css">
</head>

<body>
    <header>
        <?php include __DIR__ . '/../resources/header/header.php'; ?>
    </header>
    <main>

    <div class="legal-container">
        <div class="legal-content">
            <h1>Privacy Policy</h1>

            <h2>Introduction</h2>
            <p>This Privacy Policy describes how Argo Books ("we", "us", or "our") collects, uses, and discloses
                your information when you use our website and community forums (collectively, our "Website").</p>
            <p>We respect your privacy and are committed to protecting your personal data. This Privacy Policy will
                inform you about how we look after your personal data when you visit our Website or use our Argo Books
                application and tell you about your privacy rights and how the law protects you.</p>

            <h2>Website Information</h2>
            <p>To help us improve the Argo Books website and provide you with our services, we collect the following types of information:</p>

            <h3>Data We Collect on the website</h3>

            <h4>Account Information</h4>
            <p>When you register for an account on our Website, we collect:</p>
            <ul>
                <li>Username.</li>
                <li>Email address.</li>
                <li>Password (stored as a one-way hash, never in plain text).</li>
            </ul>

            <h4>User-Generated Content</h4>
            <p>We store content that you create or upload when using our Website, including:</p>
            <ul>
                <li>Posts and comments in the community forum.</li>
                <li>Up-votes and down-votes in the community forum.</li>
            </ul>

            <h4>License Information</h4>
            <p>When you purchase a license key through our Website, we store:</p>
            <ul>
                <li>Your email address associated with the license.</li>
                <li>Purchase date and license details.</li>
            </ul>

            <h4>Subscription Information</h4>
            <p>When you subscribe to Argo Books Premium, we store:</p>
            <ul>
                <li>Subscription status and billing cycle.</li>
                <li>Your Stripe customer and subscription IDs.</li>
                <li>The invoice ID and amount of each payment.</li>
                <li>Subscription start and end dates.</li>
            </ul>
            <p>We do not store credit card numbers. Payment processing is handled securely by our payment providers.</p>

            <h4>Payment Portal Information</h4>
            <p>When you use the payment portal to publish invoices for online payment, we store:</p>
            <ul>
                <li>Invoice data (customer name, amounts, line items, due dates).</li>
                <li>Connected payment provider type (Stripe or Square).</li>
                <li>Authentication tokens for your connected payment accounts.</li>
                <li>Payment status for each published invoice.</li>
            </ul>
            <p>We do not store your customers' credit card or bank details. All payment processing is handled directly by the connected payment provider.</p>

            <h4>Free Receipt Scanner</h4>
            <p>The free receipt scanner on our Website sends the image you upload to Google Gemini to be read
                and returns the result to your browser. We use Gemini's paid service, so under the Gemini API terms Google does not use what we send to improve its products. The image is deleted from our server as soon as it has
                been sent onward, and neither the image nor what was read from it is kept. Submissions are
                checked by Cloudflare Turnstile so that the scanner cannot be used by automated traffic.</p>

            <h4>Technical Information</h4>
            <p>We automatically collect certain information when you visit our Website:</p>
            <ul>
                <li>IP address (used for security and to determine your general location).</li>
                <li>Browser type and version.</li>
                <li>Operating system.</li>
                <li>Referral source.</li>
                <li>Page views.</li>
            </ul>

            <h3>How We Use Your Website Information</h3>
            <p>We use the information we collect from our Website for the following purposes:</p>

            <p><strong>Provide and maintain our Website</strong>: Including registering you for an account, providing
                customer support, and processing transactions.</p>
            <p><strong>Improve our Website</strong>: We analyze usage patterns to enhance our website and products.</p>
            <p><strong>Communication</strong>: We may use your email address to send you important notices, such as
                changes to our terms, conditions, and policies. We may also send you messages related to your account
                activity or inquiries.</p>
            <p><strong>Security</strong>: We use information to verify accounts, prevent fraud, and monitor for
                suspicious or illegal activity.</p>

            <h3>Website Data Retention</h3>
            <p>We retain your personal information only for as long as necessary to fulfill the purposes for which we
                collected it, including for the purposes of satisfying any legal, accounting, or reporting requirements.
            </p>
            <p>We reserve the right to remove accounts that have been inactive for an extended period. If we ever
                remove an inactive account, we will first email the registered address with instructions on how to keep
                the account active, and give you an opportunity to respond before any data is deleted.</p>
            <p>When you choose to delete your account, it is scheduled for permanent deletion after a 30-day grace
                period. Signing back in during that period cancels the deletion. After the grace period, the account and
                its associated data are permanently removed from our system.</p>

            <h3>Website Data Security</h3>
            <p>We have implemented appropriate security measures to prevent your personal data from being accidentally
                lost, used, or accessed in an unauthorized way, altered, or disclosed. We limit access to your personal
                data to employees.</p>

            <h3>Your Rights Regarding Website Data</h3>
            <p>Depending on your location, you may have certain rights regarding your personal information, including:
            </p>

            <ul>
                <li><strong>Access</strong>: You can request copies of your personal information.</li>
                <li><strong>Correction</strong>: You can ask us to rectify inaccurate personal information.</li>
                <li><strong>Erasure</strong>: You can ask us to delete your personal information in certain circumstances.
                </li>
                <li><strong>Restriction</strong>: You can ask us to restrict the processing of your personal information.</li>
                <li><strong>Data portability</strong>: You may have the right to obtain and reuse your personal information
                    across different services.</li>
            </ul>

            <h3>Website Cookie Policy</h3>
            <p>Our Website uses cookies and similar tracking technologies to track activity on our Website and hold
                certain information. Cookies are files with a small amount of data which may include an anonymous unique
                identifier.</p>
            <p>You can instruct your browser to refuse all cookies or to indicate when a cookie is being sent. However,
                if you do not accept cookies, you may not be able to use some portions of our Website.</p>

            <h2>Argo Books Desktop Application Data</h2>
            <p>Usage data is collected to help us improve Argo Books. We use it to understand how the
                <strong>desktop software</strong> is used, identify and fix bugs, diagnose performance issues,
                prioritize new features, and optimize the app for different regions. Usage data is on by default and
                is uploaded to our servers while the application runs and when you close it. You remain in control of
                your data: you can view what has been collected on your device, delete it, or turn usage data off, at
                any time.</p>

            <p>Most of what we collect describes how the application behaves and cannot be traced back to you.
                There are two exceptions:</p>
            <ul>
                <li>Each device is given an identifier so we can tell one device's activity apart from
                    another's. It is a one way hash of an identifier your operating system already holds: the
                    Cryptography MachineGuid on Windows, the platform UUID on macOS, and the machine id on
                    Linux. We cannot reverse the hash to recover that value, and it is not derived from your
                    name or your email, nor is it linked to your Argo Books account. It survives reinstalling
                    Argo Books, and every installation on that computer shares it.</li>
                <li>If you create or open a company, we collect the business profile described below, which
                    includes the company name you entered.</li>
            </ul>

            <h3>Data We Collect in the Desktop Software</h3>
            <p>We collect this for two reasons: to find what is broken or slow and fix it, and to see which parts
                of Argo Books people use so that we know what to build next. The desktop application
                collects:</p>
            <ul>
                <li><strong>Error data</strong>: When something goes wrong, what kind of failure it was and which
                    part of our own program it happened in, so that we can find it and fix it. This points at our
                    own code, never at your files or what is in them. Where we expect a problem and record it as a
                    warning, we also send a short description that we wrote ourselves. The text of an error
                    produced by your computer or by another program is never sent.</li>
                <li><strong>Startup timing</strong>: How long the application took to open, so we can find out how
                    slow it is on hardware we do not have.</li>
                <li><strong>Session data</strong>: When you opened and closed the application, how long it stayed
                    open, which version you are running, and which operating system you are on with its
                    version number, such as Windows 11 24H2.</li>
                <li><strong>Outside services</strong>: Which service the application contacted (Google Sheets,
                    Google Gemini, Open Exchange Rates, or receipt scanning), how long it took to answer, and
                    whether it worked. What each of those services receives is listed under "Who Else
                    Handles Your Data".</li>
                <li><strong>Feature usage</strong>: Which features you use, such as scanning a receipt or
                    generating a report, so that we know what to improve.</li>
                <li><strong>Export data</strong>: The kind of export you ran (Excel, Google Sheets, backup and so
                    on), how long it took, and how large the file was.</li>
                <li><strong>Geographic data</strong>: Country, region and timezone, so that we know where Argo
                    Books is being used.</li>
                <li><strong>Timestamp</strong>: When the action occurred.</li>
                <li><strong>Business profile</strong>: See the section immediately below.</li>
            </ul>

            <h3>Business Profile Data</h3>
            <p>When you create or open a company in the desktop application, we collect the details you entered
                describing that business:</p>
            <ul>
                <li>Company name.</li>
                <li>Business type (sole proprietorship, partnership, corporation, and so on).</li>
                <li>Industry.</li>
                <li>Country the business operates in.</li>
                <li>Currency the books are kept in.</li>
                <li>Language the application is displayed in.</li>
                <li>How many records of each kind the company holds, such as the number of invoices, customers
                    and employees. The records themselves are never sent.</li>
            </ul>
            <p>We collect this to understand what kinds of businesses use Argo Books, which industries,
                currencies and languages to prioritize, and which markets to build for. We do not sell it, share it with
                advertisers, or use it to contact you. If you use the built-in sample company, none of this is
                sent: its details ship with the demo file and are the same on every install.</p>
            <p>We recognize that for a sole trader a company name is often a personal name. If you would rather
                this was not collected, turn usage data off, use a business name that is not your own when you
                create the company, or email us at <a class="link" href="mailto:contact@argorobots.com">contact@argorobots.com</a> and we
                will delete what has already been collected for your installation.</p>

            <h3>Setup Tips by Email</h3>
            <p>When you create a company, the setup steps include an optional Email field. If you fill it in, we
                store that address with the company's country, the language Argo Books is set to, the version of
                the app, whether you use Windows, macOS or Linux, and the date you signed up. Over the following
                two weeks we send five short emails with setup tips: getting your records in, sending invoices,
                payroll or reports, sales tax and what Premium adds. The country decides which payroll and sales
                tax emails you get. Every email has an unsubscribe link, and the emails stop on their own once
                that address buys Premium, which we check against our Premium records. Leave the field empty and
                nothing is stored or sent. We do not share the address or use it for anything else. If you
                unsubscribe, we keep the address only as a record that it must not be emailed again, and you can
                ask us at <a class="link" href="mailto:contact@argorobots.com">contact@argorobots.com</a> to
                delete it.</p>

            <h3>Receipt Scanning, Bank Statements and Spreadsheet Import</h3>
            <p>These features cannot run on your computer alone, so the file you give them leaves your
                device. When you scan a receipt, the image is sent to our server, which passes it to Google
                Gemini and returns the vendor, date, totals and line items that were read from it. A bank
                statement in PDF form is always read this way. A spreadsheet, and a bank statement in CSV or
                spreadsheet form, go the same way only when the built in importer cannot read the file on its
                own. Our server holds the Google API key so that your copy of Argo Books does not have to, and
                it passes the file through without storing it.</p>
            <p>This means the contents of a receipt you scan, of a bank statement read this way, and of a
                spreadsheet imported this way, are processed by Google. Their handling of it is governed by the
                <a class="link" href="https://ai.google.dev/gemini-api/terms" target="_blank">Gemini API
                terms</a>. We use Gemini's paid service, so under those terms Google does not use what we send to improve its products. All three are optional, and anything they produce can be typed in by hand
                instead.</p>

            <h3>Finding a US Employee's Local Tax Area</h3>
            <p>For US payroll, the employee window has a "Find from address" button. When you click it, the
                employee's street address, city, state and ZIP code are sent from your computer to the US Census
                Bureau's free geocoder, which returns
                the town and school district so Argo Books can choose the right local tax area. Nothing is sent
                unless you click the button, it does not pass through our server, and the rest of the employee's
                record stays on your computer. Without it, you pick the area from a list.</p>

            <h3>What Stays On Your Computer</h3>
            <p>Your company file lives on your own computer. Your ledger, invoices, customers, suppliers and
                payroll records, including employee names, social insurance or Social Security numbers and pay history, are written
                there and are never uploaded to us. Backups are written to a folder you choose on your own
                machine. When you set a password on a company file, that file is encrypted with AES-256. The
                only exceptions are the ones described above: files you hand to receipt scanning, bank statement
                import or spreadsheet import, and an address you look up with "Find from address". If you connect a phone, a copy of your books also passes through our
                server, end-to-end encrypted so that we cannot read it, as described under "Argo Books Mobile App".</p>

            <h3>What We Never Collect</h3>
            <p>In the usage data described above we never collect financial data, transaction data, customer
                names, vendor names, file paths, or document contents. We do not collect city-level location. Your IP address is visible to
                our server during the upload itself (as with any web request) and is used to derive your country
                and region, but the IP address itself is not stored alongside the collected data. Apart from the
                business profile above, the data collected describes how the application is used, not what you use
                it for.</p>

            <p>Usage data from the application is kept apart from the analytics on our Website, with one
                deliberate exception. When you download Argo Books from our Website, the download link carries a
                signed token derived from your website visitor id. The application sends that token once, the
                first time it runs, so that we can tell which advertisement, video or link led to an install.
                That single event joins one website visit to one installation. The token is never sent again,
                and nothing else you do in the application is connected to your website browsing.</p>

            <h3>How We Use This Data</h3>
            <p>We use this data to:</p>
            <ul>
                <li>Understand how users interact with our desktop software globally.</li>
                <li>Identify and fix errors and bugs that users encounter.</li>
                <li>Identify performance issues and bottlenecks in different regions.</li>
                <li>Prioritize feature development based on actual usage patterns.</li>
                <li>Optimize the software for different geographic regions and network conditions.</li>
                <li>Understand which kinds of businesses use Argo Books, so we build for the right ones.</li>
                <li>Improve the overall user experience.</li>
            </ul>
            <p>We do not sell this data, share it with advertisers, or use it to build advertising profiles.</p>

            <h3>Managing Your Data</h3>
            <p>Usage data is on by default, and you remain in control of it:</p>
            <ul>
                <li><strong>Turn it off</strong>: Open <em>Settings</em>, go to the <em>General</em> tab, and turn off
                    <em>Send usage data</em> under <em>Usage Data</em>. From then on nothing is collected or sent,
                    including error and crash reports, and the usage data stored on your computer is deleted.</li>
                <li><strong>View your data</strong>: Open <em>Settings</em>, go to the <em>General</em> tab, and
                    press <em>View Data</em> under <em>Usage Data</em>. This opens the folder on your computer
                    holding the events that are waiting to be sent, and events are removed from it once they have
                    been uploaded. The files are plain JSON that you can read or copy.</li>
                <li><strong>Delete your data</strong>: <em>Delete All Data</em>, beside that button, removes every
                    piece of usage data stored on your computer. That clears the local copy. To also remove data
                    that has already been uploaded to our servers, email
                    <a class="link" href="mailto:contact@argorobots.com">contact@argorobots.com</a> and we will
                    delete it.</li>
                <li><strong>Ask what we hold</strong>: Email us from the same address and we will tell you what has
                    been collected for your installation, and delete it on request. Depending on where you live you
                    may have a legal right to this, and we will honour it regardless of where you live.</li>
            </ul>

            <h2>Argo Books Mobile App</h2>
            <p>The Argo Books app for Android and iPhone works alongside Argo Books on your computer. It shows your books,
                scans receipts, and records expenses, income, trips, invoices and payments that are then added to
                the company file on your computer. It shows your own books only once it is paired with a company
                in Argo Books on your computer, and it has no account of its own.</p>

            <h3>Sample Books</h3>
            <p>Without pairing, the phone can open a sample company built into the app. The sample books stay
                on the phone and nothing in them is sent anywhere: a receipt you scan into them is read on the
                phone with made-up results, rather than by our server or Google Gemini. Leaving the sample books
                deletes everything you added to them.</p>

            <h3>Pairing a Phone</h3>
            <p>You pair the phone by scanning the QR code Argo Books shows on your computer, or by typing the
                short code shown beside it. A pairing code lasts 10 minutes and works once. When you pair:</p>
            <ul>
                <li>Your computer sends our server the company's name, so the phone can show which company it
                    joined.</li>
                <li>The phone sends our server its device name, the name the phone gives itself, such as
                    "Pixel 9a" on Android or "iPhone" on an iPhone, so that your computer can list the phones that are connected.</li>
                <li>The key that encrypts your books reaches the phone either inside the QR code or encrypted for
                    that phone alone, so our server never holds it in a form it can use.</li>
            </ul>
            <p>For each paired phone, our server keeps its device name, a hashed copy of the token the phone
                signs in with, an identifier for the company, a one-way hash of your license key (or of your
                computer's identifier on the free plan) that ties the phone to your copy of Argo Books, and when
                the phone last synced. So that the phone's receipt reads count against the plan of the computer
                that receives its items, our server also keeps an encrypted copy of that computer's license key.
                The pairing code and the company name sent with it are deleted within a day of the code
                expiring.</p>

            <h3>Syncing Your Books</h3>
            <p>Your books travel between your computer and your phone through our server, end-to-end encrypted.
                They are encrypted on the device that sends them, with a key that only your computer and your
                paired phones hold, so our server stores them but cannot read them. This covers the copy of your
                books your computer sends for the phone to show, and everything the phone sends back, such as
                expenses, income, trips, invoices and payments, the customer and supplier details on them, and
                the receipt pictures attached to them. The copy sent to the phone leaves out employees' identity
                numbers, addresses, tax claims and pay rates, which stay on your computer.</p>
            <p>Our server keeps one current copy of the books for each company, replacing it each time your
                computer sends a new one. What the phone sends waits on our server until your computer has added
                it to the company file, and is deleted then. When no phone is paired with the company any more,
                anything still waiting that was sent more than 90 days ago is deleted, and once nothing is waiting
                the copy of the books is deleted too. While a phone stays paired there is no other time limit, so
                the latest copy stays on our server. Anything you make while
                the phone is offline waits on the phone and is sent in the background once it has a connection
                again.</p>

            <h3>Reading Receipts</h3>
            <p>When you choose to have the phone read a receipt, the photo or PDF is sent from the phone to our
                server, which passes it to Google Gemini and returns the vendor, date, totals and line items that
                were read from it. This step is not end-to-end encrypted, because Google has to see the receipt to
                read it, and it is the same service that reads receipts on the computer. Our server passes the
                file through without storing it. It records that a read took place, to count it against your
                plan's monthly allowance, along with how long the read took and how large the file was, but not
                the picture or what was read from it. Google's handling of the receipt is governed by the
                <a class="link" href="https://ai.google.dev/gemini-api/terms" target="_blank">Gemini API
                terms</a>. We use Gemini's paid service, so under those terms Google does not use what we send to improve its products. Reading is optional, and the details can be typed in by hand instead. A receipt picture
                you keep with an expense reaches your computer end-to-end encrypted, as described above.</p>

            <h3>The Scanners</h3>
            <p>On iPhone, the receipt scanner and the QR code scanner used for pairing are Apple's own, built
                into iOS. They run on the phone and send nothing to Apple or Google.</p>
            <p>On Android, the receipt scanner and the QR code scanner are Google's ML Kit scanners,
                provided through Google Play services. The scanning runs on the phone. Google says ML Kit may send
                Google diagnostic and usage information, such as the phone's model and Android version, the app's
                name and version, an identifier for the installation that is not meant to identify you, and
                performance and error figures. This is covered by Google's
                <a class="link" href="https://developers.google.com/ml-kit/terms" target="_blank">ML Kit terms
                and privacy</a> and described in its
                <a class="link" href="https://developers.google.com/ml-kit/android-data-disclosure" target="_blank">ML
                Kit data disclosure</a>.</p>

            <h3>Permissions</h3>
            <ul>
                <li><strong>Camera</strong>: on iPhone, used for the receipt scanner and for scanning the pairing
                    code. On Android, used only to take a plain photo of a receipt on phones where Google's
                    scanner cannot run.</li>
                <li><strong>Photos and files</strong>: the app uses the phone's own photo and file pickers, so it
                    sees only the pictures and files you pick, or the ones you share to it from another app. It
                    does not ask for access to your photo library or storage.</li>
                <li><strong>Face ID, Touch ID, fingerprint and screen lock</strong>: used only for the app lock described below.</li>
                <li><strong>Network and background work</strong>: used to sync, and to send what you made offline
                    once the phone is connected again.</li>
            </ul>
            <p>The app does not ask for your location, your contacts or your advertising ID.</p>

            <h3>What Stays On Your Phone</h3>
            <p>The books on your phone are stored encrypted, with a key kept in the phone's secure storage. The
                app lock uses the phone's own lock prompt, which checks your face, fingerprint, passcode or screen
                lock on the phone and tells the app only whether it matched. Phone backups, including iCloud
                backups, carry at most the app's display settings: the books, unsent items, files and pairing keys
                stay on the phone. The home screen widgets show a short summary that the app saves for them on the
                phone. On Android the app keeps its screens out of screenshots and the recent apps view, and on
                iPhone it covers them while the app is in the app switcher.</p>

            <h3>No Analytics or Ads</h3>
            <p>The phone app has no analytics, no crash reporting and no ads, and it does not collect the usage
                data described above for the desktop application. Apart from the ML Kit information Android phones
                send Google, described above, the app connects only to our server.</p>

            <h3>Removing a Phone and Deleting Data</h3>
            <p>Removing a company from the phone deletes its books, and anything not yet sent, from the phone,
                and tells our server to forget that phone, so its sign in stops working. You can also disconnect
                a phone from Argo Books on your computer. Items the phone has already sent stay on our server until
                your computer adds them to the company file, and the copy of the books is deleted once no phone is
                paired and nothing is waiting. Uninstalling the app removes everything it keeps on the phone. To
                ask what our server holds for your phones, or to have it deleted sooner, email
                <a class="link" href="mailto:contact@argorobots.com">contact@argorobots.com</a>.</p>

            <h2>Google API Services</h2>
            <p>When you use the 'Export to Google Sheets' feature in our desktop application, we request access to your Google account to:</p>
            <ul>
                <li>Create spreadsheets in your Google Drive.</li>
                <li>Write chart data to those spreadsheets.</li>
            </ul>
            <p>We use this data only to perform the export you requested. We do not store, share, or use your Google data for any other purpose. All data remains in your Google Drive under your control.</p>
            <p>Our use of information received from Google APIs adheres to the <a class="link" href="https://developers.google.com/terms/api-services-user-data-policy" target="_blank">Google API Services User Data Policy</a>, including the Limited Use requirements.</p>
            <p>The first time you use the Google Sheets export feature, you will be prompted to sign in to your Google account and grant permission to the application. You can revoke this access at any time through your <a class="link" href="https://myaccount.google.com/permissions" target="_blank">Google Account permissions page</a>.</p>
          
            <h2>Shopify App</h2>
            <p>When a store installs the Argo Books app from the Shopify App Store, the app reads that store's
                data with the access the store owner approves. It only reads: it cannot change the store or
                move money.</p>

            <h3>What the App Reads</h3>
            <ul>
                <li>Orders, with their products, prices, discounts, shipping and tax.</li>
                <li>Refunds.</li>
                <li>Transactions, with their Shopify Payments fees.</li>
                <li>Payouts to the store's bank account.</li>
                <li>The customer's name and address on each order. Customers' email addresses and phone
                    numbers are not requested.</li>
            </ul>

            <h3>What We Keep</h3>
            <p>Our server keeps what the app needs to show the store's numbers inside Shopify and to know what
                has already been brought into Argo Books:</p>
            <ul>
                <li>Each order's name, such as #1001, and its totals: subtotal, discounts, shipping, tax,
                    refunds and fees.</li>
                <li>Each order's tax lines, by name and rate.</li>
                <li>The country and province or state each order was sent to, used to work out where its
                    tax is owed.</li>
                <li>Each refund's amount and tax, and each payout's amount, date and status.</li>
                <li>The store's name, Shopify address, country, currency, time zone and plan, and its
                    Shopify access keys, which are encrypted.</li>
                <li>The name of the Argo Books company the store is connected to, an identifier for that
                    computer, and the summary of sales tax and matched payouts that Argo Books sends so the
                    app can show it.</li>
            </ul>
            <p>Customer names and addresses are not stored by our website. When Argo Books on the store
                owner's computer asks for new orders, they are read from Shopify at that moment and passed
                straight through to that computer. There, Argo Books records the customer's name on the sale
                and the country and province or state its tax is owed to.</p>

            <h3>How Long We Keep It</h3>
            <p>We keep this data while the app is installed. When the store uninstalls the app, Shopify asks
                us 48 hours later to delete the store's data, and we delete it then. If that request does not
                arrive, we delete the data 30 days after the uninstall. When a store's customer asks Shopify
                to delete their data, we clear the country and province or state of that customer's
                orders. A record that a paid plan existed stays in our billing records, without an email
                address or a link to the store.</p>
            <p>A Premium key issued through a paid Shopify plan, and the identifier of the computer it was
                activated on, are kept as a licence record after the store's data is deleted. Argo Books on
                that computer checks its key against this record, which is how it learns that the plan has
                ended. The record is not deleted on a schedule; email us to have it removed.</p>

            <h3>Asking for Deletion</h3>
            <p>Uninstalling the app from the store's Shopify admin deletes the store's data as described
                above. To ask for it to be deleted sooner, or to ask what we hold, email
                <a class="link" href="mailto:contact@argorobots.com">contact@argorobots.com</a> with the
                store's Shopify address. Records already brought into Argo Books stay in the company file on
                the store owner's computer, which we cannot reach.</p>

            <h2>Catch-up Bookkeeping</h2>
            <p>Catch-up bookkeeping builds a set of books on our website from the bank statements, exports and
                receipts you upload. Each file is sent to Google Gemini to be read and is deleted from our server
                as soon as it has been read. We use Gemini's paid service, so under the
                <a class="link" href="https://ai.google.dev/gemini-api/terms" target="_blank">Gemini API
                terms</a> Google does not use what we send to improve its products.</p>
            <p>What we keep for your books:</p>
            <ul>
                <li>The transactions, balances and account names read from your files, the books built from
                    them, and what you said your business does, all stored encrypted.</li>
                <li>The name and size of each file you uploaded.</li>
                <li>Your email address, if you give it to us or enter it when you pay, so that we can send you the
                    link to your books.</li>
                <li>The payment reference, amount and date, when you pay. Stripe handles the payment itself, and
                    we never see your card details.</li>
                <li>A one-way hash of your IP address, used to limit abuse.</li>
            </ul>
            <p>Your books can be opened by anyone who has their link, so keep it private. We store only a hash of
                the secret in the link, not the link itself.</p>
            <p>A free preview is deleted 7 days after you start it, and books you have paid for are deleted 60
                days after payment. Deletion removes everything listed above apart from the record of the payment
                that Stripe keeps on its side. To have your books deleted sooner, email
                <a class="link" href="mailto:contact@argorobots.com">contact@argorobots.com</a> with the link to
                them.</p>

            <h2>Who Else Handles Your Data</h2>
            <p>We use the services below to run Argo Books. Each one receives only what it needs for the job
                named beside it, and none of them receives your company file.</p>
            <ul>
                <li><strong>Google</strong>: receipt images and imported spreadsheets, so that they can be read,
                    the files you upload for catch-up bookkeeping, your Google Drive only when you use Export to
                    Google Sheets, and, on the phone, the diagnostic information Google's ML Kit scanners send
                    on Android.</li>
                <li><strong>Stripe</strong>: paying for Premium, collecting sales tax on it, and running the
                    subscription afterwards, and paying for catch-up bookkeeping.</li>
                <li><strong>Stripe and Square</strong>: invoice payments your own customers make through the
                    payment portal.</li>
                <li><strong>Shopify</strong>: billing for the Shopify app's paid plans, and the store data
                    described under "Shopify App".</li>
                <li><strong>Resend</strong>: sending email, such as invoices, account notices, license keys and setup tips.</li>
                <li><strong>Cloudflare</strong>: checking that form and scanner submissions come from a person.</li>
                <li><strong>ipinfo</strong>: your IP address, to find which country you are visiting from.</li>
                <li><strong>Open Exchange Rates</strong>: currency rates, requested without sending anything
                    that describes you.</li>
                <li><strong>US Census Bureau</strong>: a street address, city, state and ZIP code, only when you
                    click "Find from address" for a US employee, to find its local tax area.</li>
            </ul>
            <p>We do not sell your data and we do not share it with advertisers.</p>

            <h2>Where Your Data Is Held</h2>
            <p>Our website, our database and the usage data described above are held on servers in Canada.</p>
            <p>The services listed above operate internationally, so some data is processed outside Canada. A
                receipt you scan is read by Google, a payment you make is handled by Stripe,
                and email is sent through Resend, each under that provider's own safeguards. Your company file
                is not sent to any of them.</p>

            <h2>Who We Are and Which Law Applies</h2>
            <p>Argo Books is operated from Canada, and Canadian privacy law applies to the data described in
                this policy. If you live somewhere that grants you additional rights over your personal data,
                such as the United Kingdom or the European Union, we will honour the rights listed above
                wherever you live rather than asking you to show where you are. To exercise any of them, email
                <a class="link" href="mailto:contact@argorobots.com">contact@argorobots.com</a>.</p>

            <h2>Children's Privacy</h2>
            <p>Our Website does not address anyone under the age of 18 ("Children"). We do not knowingly collect
                personally identifiable information from anyone under the age of 18. If you are a parent or guardian and
                you are aware that your Child has provided us with personal data, please contact us. If we become aware
                that we have collected personal data from children without verification of parental consent, we take
                steps to remove that information from our servers.</p>

            <h2>Changes to This Privacy Policy</h2>
            <p>We may update our Privacy Policy from time to time. We will notify you of any changes by posting the new
                Privacy Policy on this page and updating the "Last updated" date.</p>
            <p>You are advised to review this Privacy Policy periodically for any changes. Changes to this Privacy
                Policy are effective when they are posted on this page.</p>

            <h2>Contact Us</h2>
            <p>If you have any questions about this Privacy Policy, please contact us:</p>
            <ul>
                <li>By email: <a class="link" href="mailto:contact@argorobots.com">contact@argorobots.com</a>.</li>
            </ul>
            <p>Please don't send unsolicited sales or marketing emails to this address.</p>

            <p class="last-updated">Last updated: December 31, 2026</p>
        </div>
    </div>

    </main>

    <footer class="footer">
        <?php include __DIR__ . '/../resources/footer/footer.php'; ?>
    </footer>
</body>

</html>