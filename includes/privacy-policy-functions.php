<?php

require_once __DIR__ . "/blog-functions.php";

function ultimatePrivacyEscape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

function ultimatePrivacySanitizeHtml(string $html): string
{
    return ultimateBlogSanitizeHtml($html, false);
}

function ultimatePrivacyFail(string $context, string $error): void
{
    error_log("Ultimate privacy policy: " . $context . ": " . $error);
    http_response_code(500);
    exit("The privacy policy could not be processed. Please try again later.");
}

function ultimatePrivacyInitialSections(): array
{
    return [
        [
            "Welcome to Ultimate",
            "<p><strong>Your Privacy. Your Trust. Our Responsibility.</strong></p>
             <p><strong>Last Updated:</strong> November 8, 2026.</p>
             <p>Welcome to Ultimate.</p>
             <p>At Ultimate, we believe that trust is the foundation of every meaningful connection, transaction and experience.</p>
             <p>Whether you are exploring products, discovering services, registering as a vendor, communicating with other members or interacting with our customer support team, your privacy matters to us.</p>
             <p>This Privacy Policy explains how Ultimate collects, uses, stores, protects and manages your personal information when you access our website, use our services or interact with our platform.</p>
             <p>By using Ultimate, you acknowledge that you have had the opportunity to read this Privacy Policy.</p>"
        ],
        [
            "Section 1: About Ultimate",
            "<p>Ultimate is a digital marketplace designed to connect people, businesses, vendors and service providers through a unified online platform.</p>
             <p>Our services may include product and service listings, vendor accounts, user profiles, reviews, ratings, customer support, website communications and other features introduced as the platform develops.</p>
             <p>This Privacy Policy applies to individuals who visit, register on, interact with or otherwise use Ultimate.</p>
             <p>Throughout this document, the terms “Ultimate”, “we”, “our” and “us” refer to the Ultimate platform and its operating organisation.</p>"
        ],
        [
            "Section 2: Information We Collect",
            "<p>We collect information necessary to operate, maintain, secure and improve our platform.</p>
             <p>Depending on how you use Ultimate, the information we collect may include:</p>
             <p><strong>A. Personal and Account Information</strong></p>
             <ul><li>Full name.</li><li>Email address.</li><li>Phone number.</li><li>Username and account credentials.</li><li>Profile information.</li><li>Other information voluntarily provided during registration.</li></ul>
             <p><strong>B. Vendor Information</strong></p>
             <p>Individuals applying to become vendors may be asked to provide additional information, including:</p>
             <ul><li>Business or trading name.</li><li>Business contact information.</li><li>Business description.</li><li>Relevant business details.</li><li>Information required for vendor application and verification processes.</li></ul>
             <p><strong>C. Listing Information</strong></p>
             <p>When users or vendors publish products or services, we may collect:</p>
             <ul><li>Product or service descriptions.</li><li>Photographs and other uploaded media.</li><li>Prices and relevant listing details.</li><li>Business or service information.</li><li>Location information voluntarily supplied for a listing.</li></ul>
             <p>Information deliberately published as part of a public listing may be visible to other visitors.</p>
             <p><strong>D. Communications and Support Information</strong></p>
             <p>When you contact Ultimate, we may collect information contained in your communication, including:</p>
             <ul><li>Emails and support messages.</li><li>Contact form submissions.</li><li>Questions submitted through our chatbot.</li><li>Information communicated through our customer care channels.</li><li>Feedback, complaints and enquiries.</li></ul>
             <p><strong>E. Technical Information</strong></p>
             <p>When you access our website, certain technical information may be collected, including:</p>
             <ul><li>IP address.</li><li>Browser type.</li><li>Device information.</li><li>Operating system.</li><li>Website usage information.</li><li>Relevant cookies and session information.</li></ul>
             <p>The information collected depends on the technologies and features actually implemented on the platform.</p>"
        ],
        [
            "Section 3: How We Use Your Information",
            "<p>Ultimate uses collected information for legitimate operational purposes, which may include:</p>
             <ul><li>Creating and managing user accounts.</li><li>Providing access to marketplace services.</li><li>Managing vendor applications and vendor accounts.</li><li>Publishing and maintaining product and service listings.</li><li>Supporting communication between platform participants.</li><li>Managing reviews, ratings and feedback.</li><li>Responding to enquiries and complaints.</li><li>Providing customer support.</li><li>Detecting suspicious activities and preventing fraud.</li><li>Maintaining website security.</li><li>Improving platform functionality and user experience.</li><li>Communicating important account and service updates.</li><li>Meeting applicable legal and regulatory obligations.</li></ul>
             <p>We do not intend to use personal information for purposes incompatible with the purposes for which it was collected.</p>"
        ],
        [
            "Section 4: Our Legal Basis for Processing",
            "<p>We process personal information only where an appropriate lawful basis exists.</p>
             <p>Depending on the circumstances, these bases may include:</p>
             <p><strong>Consent:</strong> Where you have freely agreed to a particular use of your personal information.</p>
             <p><strong>Contractual necessity:</strong> Where processing is necessary to create or manage your account, provide requested services or fulfil an agreement with you.</p>
             <p><strong>Legal obligations:</strong> Where processing is necessary to comply with applicable laws and regulations.</p>
             <p><strong>Legitimate interests:</strong> Where processing is necessary for legitimate business purposes, provided those interests do not override your fundamental rights and freedoms.</p>
             <p>Where we rely on consent, you may withdraw it, subject to applicable legal requirements. Withdrawal does not affect processing lawfully carried out before the withdrawal.</p>"
        ],
        [
            "Section 5: How We Share Information",
            "<p>Ultimate does not sell users’ personal information as a commercial product.</p>
             <p>However, information may be shared where reasonably necessary for the operation of the platform or where required by law.</p>
             <p><strong>A. Other Platform Participants</strong></p><p>Certain information you choose to publish, such as vendor profiles, product listings and service descriptions, may be visible to other users.</p>
             <p><strong>B. Service Providers</strong></p><p>We may engage trusted third-party providers to support services such as website hosting, technical maintenance, communications, security and other essential operations.</p><p>Such providers should only process personal information in accordance with appropriate instructions and safeguards.</p>
             <p><strong>C. Legal and Regulatory Authorities</strong></p><p>We may disclose relevant information where required by law, valid legal process or a legitimate regulatory requirement.</p>
             <p><strong>D. Business Transactions</strong></p><p>Where Ultimate undergoes a merger, acquisition, restructuring or transfer of business operations, relevant information may be transferred subject to appropriate safeguards and applicable law.</p>"
        ],
        [
            "Section 6: Cookies and Website Technologies",
            "<p>Ultimate may use cookies and similar technologies to support website functionality.</p>
             <p>These technologies may help us:</p>
             <ul><li>Maintain user sessions.</li><li>Remember relevant preferences.</li><li>Improve website performance.</li><li>Understand how visitors interact with our platform.</li><li>Support security and fraud prevention.</li></ul>
             <p>You may be able to manage cookies through your browser settings.</p>
             <p>Where applicable, we will obtain consent before using technologies that require it.</p>"
        ],
        [
            "Section 7: Data Security",
            "<p>We take the protection of personal information seriously.</p>
             <p>Ultimate seeks to implement appropriate technical and organisational safeguards to protect information against:</p>
             <ul><li>Unauthorised access.</li><li>Unlawful processing.</li><li>Accidental loss.</li><li>Destruction or damage.</li><li>Unauthorised disclosure or alteration.</li></ul>
             <p>Access to personal information should be restricted to authorised individuals who require it for legitimate operational purposes.</p>
             <p>Although we take reasonable steps to protect information, no internet-based system can guarantee absolute security.</p>
             <p>If a personal data breach occurs, we will take appropriate steps in accordance with applicable legal requirements.</p>"
        ],
        [
            "Section 8: Data Retention",
            "<p>Ultimate retains personal information only for as long as reasonably necessary to fulfil the purposes for which it was collected.</p>
             <p>Retention periods may depend on:</p>
             <ul><li>The nature of the information.</li><li>The purpose for which it was collected.</li><li>The continued existence of your account.</li><li>Relevant contractual obligations.</li><li>Legal and regulatory requirements.</li><li>Legitimate security and dispute-resolution needs.</li></ul>
             <p>When information is no longer required, we will take appropriate steps to delete, anonymise or securely dispose of it, subject to applicable legal requirements.</p>"
        ],
        [
            "Section 9: Your Privacy Rights",
            "<p>Subject to applicable law, you may have the right to:</p>
             <ul><li><strong>Access:</strong> Request information about personal data we hold about you.</li><li><strong>Correction:</strong> Request correction of inaccurate or incomplete information.</li><li><strong>Deletion:</strong> Request deletion of personal information where legally permissible.</li><li><strong>Restriction:</strong> Request restriction of certain processing activities.</li><li><strong>Objection:</strong> Object to certain processing activities.</li><li><strong>Data Portability:</strong> Request a copy of eligible personal information in a suitable format.</li><li><strong>Withdraw Consent:</strong> Withdraw consent where processing relies on your consent.</li><li><strong>Complain:</strong> Lodge a complaint with the appropriate data protection authority.</li></ul>
             <p>To exercise your rights, contact Ultimate through our designated privacy or customer support channel.</p>
             <p>We may need to verify your identity before responding to certain requests.</p>
             <p>Some requests may be limited by applicable legal obligations or other lawful grounds.</p>"
        ],
        [
            "Section 10: Children’s Privacy",
            "<p>Ultimate is not intended to encourage children to disclose personal information without appropriate legal authority or parental involvement where required.</p>
             <p>Where our services involve children or individuals who require additional legal protection, we will handle their personal information in accordance with applicable laws.</p>
             <p>If you believe that a child has provided personal information to Ultimate inappropriately, please contact our support team.</p>"
        ],
        [
            "Section 11: Third-Party Websites",
            "<p>Our platform may contain links to websites, services or resources operated by third parties.</p>
             <p>Ultimate does not control the privacy practices of independent third-party websites.</p>
             <p>We encourage users to review the privacy policies of those services before providing personal information.</p>"
        ],
        [
            "Section 12: Automated Systems and Artificial Intelligence",
            "<p>Ultimate may use automated technologies to support certain platform operations, including website functionality, security and customer assistance.</p>
             <p>Our current manual chatbot uses predefined questions and responses to assist visitors.</p>
             <p>If Ultimate introduces AI-powered assistance, automated profiling or other systems that materially affect how personal information is processed, we will provide appropriate information about those activities and the rights available to affected individuals.</p>
             <p>Where required by applicable law, individuals will have the right to challenge relevant automated decisions and request appropriate human intervention.</p>"
        ],
        [
            "Section 13: International Data Transfers",
            "<p>Some of the service providers supporting Ultimate may operate outside Nigeria.</p>
             <p>Where personal information is transferred internationally, Ultimate will take appropriate steps to ensure that the transfer is carried out in accordance with applicable data protection requirements.</p>"
        ],
        [
            "Section 14: Changes to This Privacy Policy",
            "<p>As Ultimate grows and introduces new services, technologies and business operations, this Privacy Policy may need to change.</p>
             <p>We reserve the right to update this document when necessary.</p>
             <p>When material changes are made, we will take appropriate steps to notify users through the website or other suitable communication channels.</p>
             <p>The latest version will always be made available on our platform, together with its updated effective date.</p>"
        ],
        [
            "Section 15: Contact Us",
            "<p>Your privacy is important to us, and we welcome questions, concerns and requests relating to your personal information.</p>
             <p>For privacy-related enquiries, requests or complaints, please contact Ultimate through our official customer support channels.</p>
             <p><strong>Email:</strong> [INSERT OFFICIAL PRIVACY OR SUPPORT EMAIL]</p>
             <p><strong>Customer Care Line:</strong> [INSERT OFFICIAL CONTACT NUMBER]</p>
             <p><strong>Business Address:</strong> [INSERT OFFICIAL BUSINESS ADDRESS]</p>
             <p><strong>Data Protection Contact:</strong> [INSERT DESIGNATED PRIVACY CONTACT, IF APPLICABLE]</p>
             <p>We will endeavour to handle legitimate privacy requests in accordance with applicable data protection requirements.</p>"
        ],
        [
            "Section 16: Our Commitment",
            "<p>At Ultimate, we believe that building a trusted digital marketplace requires more than connecting people and businesses.</p>
             <p>It requires responsibility, transparency and respect.</p>
             <p>Your information is entrusted to us, and we are committed to treating that responsibility with the seriousness it deserves.</p>
             <p><strong>ULTIMATE — Built on Trust. Driven by Possibilities.</strong></p>"
        ]
    ];
}

function ultimatePrivacySeedInitialDrafts(mysqli $connection): bool
{
    $result = mysqli_query($connection, "SELECT id FROM privacy_policy_sections LIMIT 1");
    if(!$result){
        throw new RuntimeException("Unable to check privacy policy sections: " . mysqli_error($connection));
    }
    $hasSections = mysqli_num_rows($result) > 0;
    mysqli_free_result($result);
    if($hasSections){
        return false;
    }

    if(!mysqli_begin_transaction($connection)){
        throw new RuntimeException("Unable to start policy initialization: " . mysqli_error($connection));
    }

    try{
        $result = mysqli_query($connection, "SELECT id FROM privacy_policy_sections LIMIT 1 FOR UPDATE");
        if(!$result){
            throw new RuntimeException("Unable to recheck privacy policy sections: " . mysqli_error($connection));
        }
        $hasSections = mysqli_num_rows($result) > 0;
        mysqli_free_result($result);
        if($hasSections){
            if(!mysqli_commit($connection)){
                throw new RuntimeException("Unable to finish policy initialization check: " . mysqli_error($connection));
            }
            return false;
        }

        $statement = mysqli_prepare(
            $connection,
            "INSERT INTO privacy_policy_sections
                (section_title, section_content, display_order, status, created_at, updated_at)
             VALUES (?, ?, ?, 'Draft', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)"
        );
        if(!$statement){
            throw new RuntimeException("Unable to prepare initial policy sections: " . mysqli_error($connection));
        }

        foreach(ultimatePrivacyInitialSections() as $order => $section){
            $title = $section[0];
            $content = $section[1];
            if(!mysqli_stmt_bind_param($statement, "ssi", $title, $content, $order)){
                throw new RuntimeException("Unable to bind an initial policy section: " . mysqli_stmt_error($statement));
            }
            if(!mysqli_stmt_execute($statement)){
                throw new RuntimeException("Unable to insert an initial policy section: " . mysqli_stmt_error($statement));
            }
        }
        mysqli_stmt_close($statement);
        $statement = null;
        if(!mysqli_commit($connection)){
            throw new RuntimeException("Unable to save initial policy sections: " . mysqli_error($connection));
        }
        return true;
    }catch(Throwable $exception){
        mysqli_rollback($connection);
        if(isset($statement) && $statement instanceof mysqli_stmt){
            mysqli_stmt_close($statement);
        }
        throw $exception;
    }
}
