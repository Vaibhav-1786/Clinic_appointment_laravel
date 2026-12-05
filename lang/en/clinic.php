<?php

return [
    'settings_title' => 'Clinic settings',
    'question' => 'Does your clinic require a receptionist?',
    'yes' => 'YES',
    'no' => 'NO',
    'yes_help' => 'Receptionists handle the front desk (current workflow).',
    'no_help' => 'I manage the front desk myself from my Doctor Dashboard.',
    'applies_to' => 'This setting applies to the whole clinic: :clinic (:count active doctor(s)). All doctors of the clinic follow it.',
    'safe_switch' => 'Switching never deletes anything. Receptionist accounts (:count at this clinic), appointments, bills, SOS alerts and records are all kept. While the answer is NO those receptionist accounts cannot sign in; if you switch back to YES they work again exactly as before.',
    'save' => 'Save setting',
    'not_member' => 'You are not an active member of the clinic you are signed in to.',
    'saved_yes' => 'Saved: your clinic uses receptionists.',
    'saved_no' => 'Saved: your clinic is doctor-managed. Front-desk tools are now in your dashboard.',
    'saved_nochange' => 'No change - the setting was already saved.',
    'msg_receptionists_disabled' => 'Your clinic is set to work without a receptionist, so receptionists cannot be created or assigned. Change the setting to YES first.',
    'msg_desk_unavailable' => 'Front-desk tools are available only to doctors of a clinic that does not use a receptionist.',
];
