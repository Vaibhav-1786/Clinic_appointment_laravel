{{-- Primary navigation for every signed-in role: one vertical sidebar, role-specific items.
     Docked on desktop (collapsible to an icon rail), slide-out below 992px. See resources/js/sidebar.js. --}}
<aside class="cc-sidebar" id="ccSidebar" data-sidebar-owner="{{ $user->id }}" aria-label="{{ __('nav.main_navigation') }}">
    <div class="cc-sidebar-head">
        <a class="cc-sidebar-brand" href="{{ route($role.'.dashboard') }}" title="ClinicConnect"><img class="cc-logo" src="{{ asset('images/logo-mark.svg') }}" alt="" width="32" height="29"><span class="cc-label">ClinicConnect</span></a>
        <button type="button" class="cc-icon-btn cc-sidebar-close" data-sidebar-toggle aria-controls="ccSidebar" aria-label="{{ __('nav.toggle') }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
    </div>
    <nav class="cc-sidebar-nav" aria-label="{{ __('nav.main_navigation') }}">
        <ul class="cc-side-list">
            <x-nav.side-link :route="$role.'.dashboard'" :match="[$role.'.dashboard']" icon="bi-grid-1x2" :label="__('nav.dashboard')" />

            @if ($role === 'patient')
                <x-nav.side-link route="patient.appointments.index" :match="['patient.appointments.*', 'appointments.*']" icon="bi-calendar3" :label="__('nav.appointments')" />
                <x-nav.side-link route="patient.queue" icon="bi-qr-code-scan" :label="__('nav.my_token')" />
                <x-nav.side-link route="patient.waitlist.index" :match="['patient.waitlist.*']" icon="bi-hourglass-split" :label="__('nav.waitlist')" />
                <x-nav.side-link route="patient.family.index" :match="['patient.family.*']" icon="bi-people" :label="__('nav.family')" />
                <x-nav.side-link route="patient.records.index" :match="['patient.records.*', 'prescriptions.*']" icon="bi-heart-pulse" :label="__('nav.health_records')" />
                <x-nav.side-link route="patient.billing.invoices" :match="['patient.billing.*', 'patient.insurance.*']" icon="bi-receipt" :label="__('nav.billing')" />
                <x-nav.side-group id="care" icon="bi-grid" :label="__('nav.care_tools')" :match="['patient.timeline', 'patient.consents.*', 'patient.visit-notes.*', 'patient.record-access', 'patient.second-opinions.*', 'patient.sos.*', 'patient.voice.*', 'patient.insurance-docs.*']">
                    <x-nav.side-sub route="patient.timeline" :label="__('nav.health_timeline')" />
                    <x-nav.side-sub route="patient.consents.index" :match="['patient.consents.*']" :label="__('nav.consent_vault')" />
                    <x-nav.side-sub route="patient.visit-notes.index" :match="['patient.visit-notes.*']" :label="__('nav.visit_notes')" />
                    <x-nav.side-sub route="patient.record-access" :label="__('nav.record_access')" />
                    <x-nav.side-sub route="patient.second-opinions.index" :match="['patient.second-opinions.*']" :label="__('nav.second_opinion')" />
                    <x-nav.side-sub route="patient.voice.index" :match="['patient.voice.*']" :label="__('nav.voice_messages')" />
                    <x-nav.side-sub route="patient.insurance-docs.index" :match="['patient.insurance-docs.*']" :label="__('nav.insurance_documents')" />
                    <x-nav.side-sub route="patient.sos.index" :match="['patient.sos.*']" :label="__('nav.sos')" />
                </x-nav.side-group>
                <x-nav.side-link route="clinics.index" :match="['clinics.*']" icon="bi-hospital" :label="__('nav.find_clinics')" />
                <x-nav.side-link route="patient.profile.show" :match="['patient.profile.*']" icon="bi-person-vcard" :label="__('nav.my_profile')" />

            @elseif ($role === 'doctor')
                @php($deskMode = app(\App\Services\Clinics\FrontDesk::class)->isDeskDoctor($user))
                <x-nav.side-group id="appointments" icon="bi-calendar2-week" :label="__('nav.appointments')" :match="['doctor.appointments.*', 'appointments.*', 'doctor.queue*', 'doctor.schedule.*', 'doctor.reminders.*', 'doctor.receptionists.*']">
                    <x-nav.side-sub route="doctor.appointments.index" :match="['doctor.appointments.*', 'appointments.*']" :label="__('nav.appointments')" />
                    <x-nav.side-sub route="doctor.queue" :match="['doctor.queue*']" :label="__('nav.my_queue')" />
                    <x-nav.side-sub route="doctor.schedule.show" :match="['doctor.schedule.*']" :label="__('nav.schedule')" />
                    <x-nav.side-sub route="doctor.reminders.index" :match="['doctor.reminders.*']" :label="__('nav.reminders')" />
                    @if (! $deskMode)<x-nav.side-sub route="doctor.receptionists.index" :match="['doctor.receptionists.*']" :label="__('nav.receptionists')" />@endif
                </x-nav.side-group>
                <x-nav.side-group id="profile" icon="bi-qr-code" :label="__('nav.my_profile')" :match="['doctor.qr.*', 'doctor.verification.*']">
                    <x-nav.side-sub route="doctor.qr.show" :match="['doctor.qr.*']" :label="__('nav.qr_profile')" />
                    <x-nav.side-sub route="doctor.verification.show" :match="['doctor.verification.*']" :label="__('nav.verification')" />
                </x-nav.side-group>
                @if ($deskMode)
                    {{-- Doctor-managed clinic: the receptionist's operational pages, run by the doctor (same controllers, doctor's own clinic + patients). --}}
                    <x-nav.side-group id="frontdesk" icon="bi-clipboard2-pulse" :label="__('nav.front_desk')" :match="['doctor.desk.*']">
                        <x-nav.side-sub route="doctor.desk.requests.index" :match="['doctor.desk.requests.*']" :label="__('nav.requests')" />
                        <x-nav.side-sub route="doctor.desk.book.create" :match="['doctor.desk.book.*', 'doctor.desk.patients.*']" :label="__('nav.book_for_patient')" />
                        <x-nav.side-sub route="doctor.desk.queue" :match="['doctor.desk.queue', 'doctor.desk.opd.*']" :label="__('nav.queue')" />
                        <x-nav.side-sub route="doctor.desk.waitlist.index" :match="['doctor.desk.waitlist.*']" :label="__('nav.waitlist')" />
                        <x-nav.side-sub route="doctor.desk.reminders.index" :match="['doctor.desk.reminders.*']" :label="__('nav.reminders')" />
                        <x-nav.side-sub route="doctor.desk.holidays.index" :match="['doctor.desk.holidays.*']" :label="__('nav.holidays')" />
                    </x-nav.side-group>
                    <x-nav.side-link route="doctor.desk.billing.dashboard" :match="['doctor.desk.billing.*', 'invoices.*', 'payments.*']" icon="bi-receipt" :label="__('nav.billing')" />
                    <x-nav.side-link route="doctor.desk.sos.index" :match="['doctor.desk.sos.*']" icon="bi-exclamation-octagon" :label="__('nav.sos')" />
                @else
                <x-nav.side-link route="doctor.billing.index" :match="['doctor.billing.*']" icon="bi-receipt" :label="__('nav.billing')" />
                @endif
                <x-nav.side-link route="doctor.settings.show" :match="['doctor.settings.*']" icon="bi-gear" :label="__('nav.settings')" />
                <x-nav.side-group id="care" icon="bi-grid" :label="__('nav.care_tools')" :match="['doctor.second-opinions.*', 'doctor.cross-clinic.*', 'doctor.voice.*']">
                    <x-nav.side-sub route="doctor.second-opinions.index" :match="['doctor.second-opinions.*']" :label="__('nav.second_opinions')" />
                    <x-nav.side-sub route="doctor.cross-clinic.index" :match="['doctor.cross-clinic.*']" :label="__('nav.shared_history')" />
                    <x-nav.side-sub route="doctor.voice.index" :match="['doctor.voice.*']" :label="__('nav.voice_messages')" />
                </x-nav.side-group>

            @elseif ($role === 'receptionist')
                <x-nav.side-link route="receptionist.book.create" :match="['receptionist.book.*']" icon="bi-telephone-plus" :label="__('nav.book_for_patient')" />
                <x-nav.side-group id="appointments" icon="bi-calendar2-week" :label="__('nav.appointments')" :match="['receptionist.requests.*', 'receptionist.appointments.*', 'appointments.*', 'receptionist.waitlist.*']">
                    <x-nav.side-sub route="receptionist.requests.index" :match="['receptionist.requests.*']" :label="__('nav.requests')" />
                    <x-nav.side-sub route="receptionist.appointments.index" :match="['receptionist.appointments.*', 'appointments.*']" :label="__('nav.appointments')" />
                    <x-nav.side-sub route="receptionist.waitlist.index" :match="['receptionist.waitlist.*']" :label="__('nav.waitlist')" />
                </x-nav.side-group>
                <x-nav.side-group id="workflow" icon="bi-diagram-3" :label="__('nav.workflow')" :match="['receptionist.queue', 'receptionist.opd.*', 'receptionist.reminders.*']">
                    <x-nav.side-sub route="receptionist.queue" :match="['receptionist.queue', 'receptionist.opd.*']" :label="__('nav.queue')" />
                    <x-nav.side-sub route="receptionist.reminders.index" :match="['receptionist.reminders.*']" :label="__('nav.reminders')" />
                </x-nav.side-group>
                <x-nav.side-link route="receptionist.billing.dashboard" :match="['receptionist.billing.*', 'invoices.*', 'payments.*']" icon="bi-receipt" :label="__('nav.billing')" />
                <x-nav.side-link route="receptionist.sos.index" :match="['receptionist.sos.*']" icon="bi-life-preserver" :label="__('nav.assistance_requests')" />

            @elseif ($role === 'admin')
                <x-nav.side-group id="billing" icon="bi-wallet2" :label="__('nav.billing')" :match="['admin.billing.*']">
                    <x-nav.side-sub route="admin.billing.overview" :label="__('nav.billing_overview')" />
                    <x-nav.side-sub route="admin.billing.invoices" :label="__('nav.invoices')" />
                    <x-nav.side-sub route="admin.billing.approvals" :label="__('nav.approvals')" />
                    <x-nav.side-sub route="admin.billing.events" :label="__('nav.billing_history')" />
                </x-nav.side-group>
                <x-nav.side-link route="admin.doctors.create" :match="['admin.doctors.create', 'admin.doctors.store', 'admin.doctors.clinics']" icon="bi-person-plus" :label="__('nav.add_doctor')" />
                <x-nav.side-link route="admin.doctors.index" :match="['admin.doctors.index', 'admin.doctors.show', 'admin.doctors.verify', 'admin.doctors.reject']" icon="bi-patch-check" :label="__('nav.doctor_verification')" />
                <x-nav.side-link route="admin.applications.index" :match="['admin.applications.*']" icon="bi-card-checklist" :label="__('nav.applications')" />
                <x-nav.side-link route="admin.clinics.index" :match="['admin.clinics.*']" icon="bi-hospital" :label="__('nav.clinics')" />
                <x-nav.side-link route="admin.staff.index" :match="['admin.staff.*']" icon="bi-people" :label="__('nav.staff')" />
                <x-nav.side-link route="admin.medicines.index" :match="['admin.medicines.*']" icon="bi-capsule" :label="__('nav.medicine_catalogue')" />
                <x-nav.side-link route="admin.documents.index" :match="['admin.documents.*']" icon="bi-file-earmark-text" :label="__('nav.documents')" />
                <x-nav.side-link route="admin.analytics.index" :match="['admin.analytics.*']" icon="bi-graph-up" :label="__('nav.analytics')" />
                <x-nav.side-group id="system" icon="bi-gear-wide-connected" :label="__('nav.system_admin')" :match="['admin.alerts.*', 'admin.audit.*']">
                    <x-nav.side-sub route="admin.alerts.index" :match="['admin.alerts.*']" :label="__('nav.alerts')" />
                    <x-nav.side-sub route="admin.audit.index" :match="['admin.audit.*']" :label="__('nav.audit_log')" />
                </x-nav.side-group>
                <x-nav.side-link route="account.security" :match="['account.*']" icon="bi-gear" :label="__('nav.account_security')" />
            @endif

            @if ($role !== 'admin')
                <x-nav.side-link route="notifications.index" :match="['notifications.*']" icon="bi-bell" :label="__('nav.all_notifications')" />
            @endif
        </ul>
    </nav>
    <div class="cc-sidebar-foot">
        <form method="POST" action="{{ route('logout') }}">@csrf
            <button class="cc-side-link cc-side-logout" type="submit" title="{{ __('nav.log_out') }}"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span class="cc-label">{{ __('nav.log_out') }}</span></button>
        </form>
    </div>
</aside>
