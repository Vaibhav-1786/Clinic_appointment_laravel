<?php

/*
 * First-time patient Terms of Service & Privacy Notice (resources/views/patient/terms.blade.php).
 * Initial DRAFT wording supplied by the project owner. It needs legal review before launch, and the Hindi / Gujarati
 * versions must come from reviewed translations: until lang/hi/consent.php and lang/gu/consent.php exist, those locales
 * fall back to this English text (config app.fallback_locale).
 */
return [
    'page_title' => 'Terms & Privacy',
    'title' => 'Terms of Service & Privacy Notice',
    'intro' => 'Before using ClinicConnect, please review and accept the following terms regarding your account, personal information and use of our services.',

    's1_title' => '1. Personal Information Collection',
    's1_body' => 'ClinicConnect may collect and process information such as your name, email address, mobile number, location, profile details and information you voluntarily provide while using the platform.',
    's2_title' => '2. Health Information & Responsible Use',
    's2_body' => 'You understand that health-related information submitted through ClinicConnect may be used to support appointment booking and clinic-related services. You are responsible for providing accurate information to the best of your knowledge. ClinicConnect is not a substitute for emergency medical services or direct professional medical advice.',
    's3_title' => '3. Data Security & Technology Risks',
    's3_body' => 'ClinicConnect uses reasonable technical and organizational measures intended to protect user information. However, no website, internet connection or electronic storage system can be guaranteed to be completely secure. Unauthorized access, cyberattacks, technical failures or other incidents may occur despite reasonable safeguards.',
    's4_title' => '4. Account Security & User Responsibility',
    's4_body' => 'You are responsible for keeping your login credentials confidential, using your account responsibly and notifying ClinicConnect if you suspect unauthorized account access. Do not share your password or OTP with anyone.',
    's5_title' => '5. Privacy, Third-Party Services & Legal Responsibilities',
    's5_body' => 'Information may be processed through service providers required to operate ClinicConnect, such as hosting, email or authentication providers, subject to applicable privacy and security requirements. ClinicConnect will handle personal information according to its published privacy practices and applicable laws. Nothing in these terms removes any rights or responsibilities that cannot legally be excluded.',

    'versions' => 'Terms version :terms · Privacy notice version :privacy',
    'scroll_hint' => 'Scroll to read all five sections, then tick the box below.',
    'checkbox' => 'I have read and agree to the Terms of Service and Privacy Notice.',
    'agree' => 'I Agree & Continue',
    'log_out' => 'Log out instead',
    'review_heading' => 'One more step before you start',
    'review_text' => 'Please review and accept the Terms of Service and Privacy Notice to continue to your patient account.',
    'no_js' => 'JavaScript is needed to show the terms window. Please enable JavaScript and reload this page.',

    'must_accept' => 'Please tick the box to confirm that you have read and agree before continuing.',
    'required_message' => 'You must accept the Terms of Service and Privacy Notice before using ClinicConnect.',
    'accepted_status' => 'Thank you. Your acceptance has been recorded.',
];
