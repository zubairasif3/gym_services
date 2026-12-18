@extends('web.layouts.app')
@section('title', __('web.booking.title'))

@section('content')

<!-- Booking Section: Dark theme, sidebar + week grid -->
<section class="booking-section-dark">
    <div class="booking-wrapper">
        <!-- Left Sidebar -->
        <aside class="booking-sidebar">
            {{-- <a href="{{ route('web.index') }}" class="booking-sidebar-logo">
                <img src="{{ asset('web/images/logo.png') }}" alt="FitScout" width="120">
            </a> --}}
            <div class="booking-profile">
                <div class="booking-avatar">
                    @if($professional->avatar_url)
                        <img src="{{ asset('storage/' . $professional->avatar_url) }}" alt="{{ $professional->name }}">
                    @else
                        <img src="{{ asset('web/images/resource/user.png') }}" alt="{{ $professional->name }}">
                    @endif
                </div>
                <h2 class="booking-profile-name">{{ $professional->name }} {{ $professional->surname }}</h2>
            </div>
            <div class="booking-sidebar-block">
                <label for="service-select" class="booking-label">{{ __('web.booking.services') }}</label>
                <select id="service-select" class="booking-select">
                    <option value="">{{ __('web.booking.select_service') }}</option>
                    @foreach($professional->services as $service)
                        <option value="{{ $service->id }}" data-price="{{ $service->price }}">
                            {{ $service->title }} - €{{ number_format((float) $service->price, 2) }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="booking-sidebar-block">
                <span class="booking-label">{{ __('web.booking.appointments') }}</span>
                <div class="booking-legend">
                    <span class="booking-legend-item"><i class="booking-legend-box booking-legend-available"></i> {{ __('web.booking.available') }}</span>
                    <span class="booking-legend-item"><i class="booking-legend-box booking-legend-waiting"></i> {{ __('web.booking.waiting') }}</span>
                    <span class="booking-legend-item"><i class="booking-legend-box booking-legend-booked"></i> {{ __('web.booking.booked') }}</span>
                    @if($isServiceOwner)
                    <span class="booking-legend-item"><i class="booking-legend-box booking-legend-google"></i> {{ __('web.booking.google_calendar') }}</span>
                    @endif
                </div>
                <p class="booking-timezone-label" id="booking-timezone-label" style="margin-top:12px;color:#9ca3af;font-size:0.75rem;">
                    {{ __('web.booking.timezone_label', ['tz' => config('app.timezone')]) }}
                </p>
            </div>
            @if($isServiceOwner)
            <div class="booking-sidebar-block" style="margin-top:auto;">
                <a href="{{ url('/admin') }}" class="booking-btn booking-btn-outline" style="display:inline-flex;align-items:center;justify-content:center;width:100%;text-decoration:none;">
                    <i class="fas fa-arrow-left me-2"></i> {{ __('web.booking.back_to_dashboard') }}
                </a>
            </div>
            @endif
        </aside>

        <!-- Main: Calendar or Confirm -->
        <main class="booking-main">
            <!-- Step: Date & Time (week grid) -->
            <div id="step-datetime" class="booking-step">
                <div id="calendar-header-placeholder" class="booking-calendar-header booking-custom-toolbar-wrap" style="display: none;"></div>
                <div id="calendar-container" class="booking-calendar-container"></div>
                <div id="calendar-no-service" class="booking-no-service" style="display: none;">
                    <p>{{ __('web.booking.no_service') }}</p>
                </div>
                <div id="calendar-error" class="booking-calendar-error" style="display: none;"></div>
            </div>

            @if(!$isServiceOwner)
            <!-- Confirmation Modal (only for clients booking; hidden for service owner) -->
            <div class="modal fade" id="bookingConfirmModal" tabindex="-1" aria-labelledby="bookingConfirmModalLabel" aria-hidden="true" data-bs-backdrop="static">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content" style="background: #2d2d2d; border: 1px solid #404040;">
                        <div class="modal-header" style="border-color: #404040;">
                            <h5 class="modal-title text-white" id="bookingConfirmModalLabel">{{ __('web.booking.confirm_appointment') }}</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body text-white">
                            <p><strong>{{ __('web.booking.service') }}</strong> <span id="modal-service"></span></p>
                            <p><strong>{{ __('web.booking.date') }}</strong> <span id="modal-date"></span></p>
                            <p><strong>{{ __('web.booking.time') }}</strong> <span id="modal-time"></span></p>
                        </div>
                        <div class="modal-footer" style="border-color: #404040;">
                            <button type="button" class="booking-btn booking-btn-outline" data-bs-dismiss="modal">{{ __('web.booking.cancel') }}</button>
                            <button type="button" class="booking-btn booking-btn-primary" id="btn-confirm-booking">
                                <i class="far fa-calendar-check"></i> {{ __('web.booking.confirm') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            @endif

            @if($isServiceOwner)
            <!-- Appointment details modal (when pro clicks a booked/waiting slot) -->
            <div id="appointment-details-modal" class="modal fade" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" style="display: none;">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content" style="background: #2d2d2d; border: 1px solid #404040;">
                        <div class="modal-header" style="border-color: #404040;">
                            <h5 class="modal-title text-white">{{ __('web.booking.appointment_details') }}</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body text-white">
                            <p><strong>{{ __('web.booking.service') }}</strong> <span id="slot-modal-service"></span></p>
                            <p><strong>{{ __('web.booking.client') }}</strong> <span id="slot-modal-client"></span></p>
                            <p><strong>{{ __('web.booking.email') }}</strong> <span id="slot-modal-email"></span></p>
                            <p><strong>{{ __('web.booking.phone') }}</strong> <span id="slot-modal-phone"></span></p>
                            <p><strong>{{ __('web.booking.date') }}</strong> <span id="slot-modal-date"></span></p>
                            <p><strong>{{ __('web.booking.time') }}</strong> <span id="slot-modal-time"></span></p>
                            <p><strong>{{ __('web.booking.status') }}</strong> <span id="slot-modal-status" class="badge"></span></p>
                        </div>
                        <div class="modal-footer d-flex justify-content-end flex-wrap gap-2" style="border-color: #404040;">
                            <button type="button" id="slot-modal-btn-reject" class="booking-btn booking-btn-outline" style="display: none; border-color:#dc3545;color:#dc3545;">
                                <i class="far fa-times-circle"></i> {{ __('web.booking.reject_appointment') }}
                            </button>
                            <button type="button" id="slot-modal-btn-confirm" class="booking-btn booking-btn-primary" style="display: none;">
                                <i class="far fa-calendar-check"></i> {{ __('web.booking.confirm') }}
                            </button>
                            <button type="button" class="booking-btn booking-btn-outline" data-bs-dismiss="modal">{{ __('web.booking.close') }}</button>
                        </div>
                    </div>
                </div>
            </div>
            @endif

            <div id="booking-messages" class="booking-messages"></div>
        </main>
    </div>
</section>

@push('styles')
<link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/main.min.css" rel="stylesheet">
<style>
.booking-section-dark {
    background: #1a1a1a;
    min-height: calc(100vh - 78px);
    padding: 0;
}
.booking-wrapper {
    display: flex;
    min-height: calc(100vh - 78px);
}
.booking-sidebar {
    width: 280px;
    min-width: 280px;
    background: #0d0d0d;
    padding: 24px;
    display: flex;
    flex-direction: column;
    gap: 24px;
    border-right: 1px solid #2d2d2d;
}
.booking-sidebar-logo {
    display: block;
}
.booking-sidebar-logo img {
    max-width: 140px;
    height: auto;
}
.booking-profile {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 12px;
}
.booking-avatar {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    overflow: hidden;
    background: #2d2d2d;
}
.booking-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.booking-profile-name {
    color: #fff;
    font-size: 1.1rem;
    font-weight: 600;
    margin: 0;
    text-align: center;
}
.booking-label {
    color: #9ca3af;
    font-size: 0.875rem;
    font-weight: 500;
    display: block;
    margin-bottom: 8px;
}
.booking-select {
    width: 100%;
    padding: 10px 12px;
    background: #fff;
    border: 1px solid #d1d5db;
    border-radius: 6px;
    color: #111;
    font-size: 0.9375rem;
}
.booking-legend {
    margin-top: 8px;
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.booking-legend-item {
    display: flex;
    align-items: center;
    gap: 8px;
    color: #e5e7eb;
    font-size: 0.875rem;
}
.booking-legend-box {
    width: 16px;
    height: 16px;
    border-radius: 3px;
    flex-shrink: 0;
}
.booking-legend-available {
    background: #00b3f1;
}
.booking-legend-waiting {
    background: #dc3545;
}
.booking-legend-booked {
    background: #28a745;
}
@if($isServiceOwner)
.booking-legend-google {
    background: #6d28d9;
}
@endif
.booking-main {
    flex: 1;
    padding: 24px;
    overflow: auto;
}
.booking-calendar-container {
    background: #2d2d2d;
    border-radius: 8px;
    padding: 16px;
    min-height: 500px;
}
.booking-no-service {
    color: #9ca3af;
    text-align: center;
    padding: 48px 24px;
}
.booking-calendar-error {
    color: #fca5a5;
    background: rgba(239, 68, 68, 0.15);
    border: 1px solid #ef4444;
    border-radius: 8px;
    padding: 12px 16px;
    margin-top: 12px;
    font-size: 0.9375rem;
}
.booking-selected-bar {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-top: 16px;
    padding: 12px 16px;
    background: #2d2d2d;
    border-radius: 8px;
    color: #e5e7eb;
    flex-wrap: wrap;
}
.booking-selected-label {
    font-weight: 600;
    color: #00b3f1;
}
.booking-btn {
    padding: 10px 20px;
    border-radius: 6px;
    font-size: 0.9375rem;
    cursor: pointer;
    border: none;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin-left: auto;
}
.booking-btn-primary {
    background: #00b3f1;
    color: #fff;
}
.booking-btn-primary:hover:not(:disabled) {
    background: #0099d4;
}
.booking-btn-outline {
    background: transparent;
    color: #00b3f1;
    border: 1px solid #00b3f1;
}
.booking-btn-outline:hover {
    background: rgba(0, 179, 241, 0.1);
}
.booking-btn-block {
    width: 100%;
    justify-content: center;
}
.booking-btn:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}
.booking-confirm-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
    flex-wrap: wrap;
    gap: 12px;
}
.booking-confirm-header h3 {
    color: #fff;
    margin: 0;
    font-size: 1.25rem;
}
.booking-confirm-body {
    max-width: 560px;
}
.booking-confirm-details {
    background: #2d2d2d;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 24px;
    color: #e5e7eb;
}
.booking-confirm-details h4,
.booking-form h4 {
    color: #fff;
    margin: 0 0 12px 0;
    font-size: 1rem;
}
.booking-confirm-details p {
    margin: 0 0 8px 0;
    font-size: 0.9375rem;
}
.booking-form .booking-form-group {
    margin-bottom: 16px;
}
.booking-form .booking-form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
}
.booking-form label {
    display: block;
    color: #e5e7eb;
    font-size: 0.875rem;
    margin-bottom: 6px;
}
.booking-input {
    width: 100%;
    padding: 10px 12px;
    background: #2d2d2d;
    border: 1px solid #404040;
    border-radius: 6px;
    color: #fff;
    font-size: 0.9375rem;
}
.booking-input:focus {
    outline: none;
    border-color: #00b3f1;
}
.booking-form-note {
    color: #9ca3af;
    font-size: 0.875rem;
    margin-bottom: 16px;
}
.booking-messages {
    margin-top: 24px;
}
.booking-messages .alert {
    padding: 16px;
    border-radius: 8px;
}
.booking-messages .alert-success {
    background: rgba(34, 197, 94, 0.15);
    color: #86efac;
    border: 1px solid #22c55e;
}
.booking-messages .alert-danger {
    background: rgba(239, 68, 68, 0.15);
    color: #fca5a5;
    border: 1px solid #ef4444;
}

/* FullCalendar dark overrides */
.booking-calendar-container .fc {
    --fc-border-color: #404040;
    --fc-page-bg-color: #2d2d2d;
    --fc-neutral-bg-color: #2d2d2d;
    --fc-list-event-hover-bg-color: #404040;
    --fc-button-bg-color: #404040;
    --fc-button-border-color: #404040;
    --fc-button-hover-bg-color: #525252;
    --fc-button-hover-border-color: #525252;
    --fc-button-active-bg-color: #00b3f1;
    --fc-button-active-border-color: #00b3f1;
    --fc-today-bg-color: rgba(0, 179, 241, 0.15);
    --fc-non-business: #252525;
    --fc-small-font-size: 0.85em;
}
.booking-calendar-container .fc-theme-standard td,
.booking-calendar-container .fc-theme-standard th {
    border-color: #404040;
}
.booking-calendar-container .fc-scrollgrid {
    border-color: #404040;
}
.booking-calendar-container .fc-col-header-cell-cushion,
.booking-calendar-container .fc-timegrid-slot-label-cushion {
    color: #9ca3af;
}
.booking-calendar-container .fc-timegrid-slot {
    min-height: 32px;
}
.booking-calendar-container .fc-timegrid-slot-lane {
    position: relative;
    z-index: 1;
}
/* Events layer: transparent so slot lane (+ buttons) shows through in empty cells;
   z-index keeps Available/Booked above the + lane after save-without-reload. */
.booking-calendar-container .fc-timegrid-col-events {
    background: transparent;
    pointer-events: none;
    z-index: 3;
}
.booking-calendar-container .fc-timegrid-col-events .fc-timegrid-event-harness {
    pointer-events: auto;
}
/* Ensure + add-slot row is visible and clickable (professional only) */
.booking-calendar-container .fc-timegrid-slot .fc-timegrid-slot-lane .booking-slot-plus-row {
    z-index: 2;
    pointer-events: auto;
}
/* Event harness: allow event to fill segment so 30-min slots are not clipped */
.booking-calendar-container .fc-timegrid-event-harness {
    overflow: visible;
}
/* 30-min slots: half-width side by side (first half left, second half right) like reference */
.booking-calendar-container .fc-timegrid-event-harness.fc-harness-first-half {
    left: 0 !important;
    width: calc(50% - 2px) !important;
}
.booking-calendar-container .fc-timegrid-event-harness.fc-harness-second-half {
    left: calc(50% + 2px) !important;
    width: calc(50% - 2px) !important;
}
.booking-calendar-container .fc-timegrid-event-harness .fc-timegrid-event {
    min-height: calc(100% - 6px);
    margin-top: 3px;
    margin-bottom: 3px;
}
/* Reference: rounded button-like event blocks, white text */
.booking-calendar-container .fc-event {
    cursor: pointer;
    border: none;
    border-radius: 8px;
    font-size: 0.8rem;
    padding: 4px 8px;
    box-sizing: border-box;
    display: flex;
    align-items: center;
    justify-content: center;
    text-align: center;
    font-weight: 500;
    padding-top: 0px;
    height: calc(100% - 6px);
    min-height: calc(100% - 6px);
}
.booking-calendar-container .fc-event .fc-event-main {
    border-radius: 8px;
    height: calc(100% - 2px);
    min-height: calc(100% - 2px);
    display: flex;
    align-items: center;
    justify-content: center;
}
.booking-calendar-container .fc-event:hover {
    opacity: 0.92;
}
/* Empty slot: light grey cell with + icon (reference second SS) */
.booking-slot-plus-row {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    height: 100%;
    min-height: 32px;
    position: absolute;
    left: 0;
    right: 0;
    top: 0;
    bottom: 0;
}
/* Each day cell contains two plus buttons: first half (e.g. 09:00) and second half (09:30) */
.booking-slot-plus-cell {
    display: block;
    margin: 2px;
    min-width: 0;
    height: calc(100% - 4px);
}
.booking-slot-plus-cell .booking-slot-plus,
.booking-slot-plus-cell .booking-slot-placeholder {
    width: 100%;
    height: 100%;
    min-height: 28px;
    box-sizing: border-box;
}
.booking-slot-plus {
    display: flex;
    align-items: center;
    justify-content: center;
    color: #9ca3af;
    font-size: 1.2rem;
    font-weight: 500;
    background: #252525;
    border: 1px solid #3b3b3b;
    border-radius: 4px;
    cursor: pointer;
    pointer-events: auto;
    transition: background 0.15s, color 0.15s, border-color 0.15s;
}
.booking-slot-plus:hover {
    background: #333;
    color: #06a7e1;
    border-color: #06a7e1;
}
.booking-slot-plus-1h {
    font-size: 0.85rem;
    font-weight: 600;
}
.booking-slot-placeholder {
    display: flex;
    align-items: center;
    justify-content: center;
    background: #252525;
    border: 1px solid #3b3b3b;
    border-radius: 4px;
    pointer-events: none;
}
.booking-calendar-container .fc .fc-toolbar-title {
    color: #ffffff;
    font-size: 1.1rem;
    font-weight: 600;
    text-transform: uppercase;
}
.booking-calendar-container .fc .fc-button {
    color: #ffffff;
}
.booking-calendar-container .fc .fc-timegrid-axis-cushion {
    color: #9ca3af;
}
.booking-calendar-container .fc-direction-ltr .fc-timegrid-slot-label-frame {
    text-align: center;
}
/* Same width for all time labels (01:00 and 11:00) – reference design */
.booking-calendar-container .fc-timegrid-axis {
    min-width: 52px;
    width: 52px;
}
.booking-calendar-container .fc-timegrid-slot-label-cushion,
.booking-calendar-container .fc-timegrid-axis-cushion {
    font-variant-numeric: tabular-nums;
    min-width: 3ch;
    display: inline-block;
    text-align: right;
}
.booking-calendar-container .fc-timegrid-slot-label {
    width: 100%;
}
.booking-calendar-container .fc-direction-ltr .fc-timegrid-slot-label-frame {
    text-align: right;
    justify-content: flex-end;
    padding-right: 8px;
}

/* Custom toolbar: week [‹][›] | [‹] MONTH [›] | [‹] YEAR [›] – reference blue bar */
.booking-custom-toolbar-wrap {
    background: #06a7e1;
    border-radius: 8px 8px 0 0;
    padding: 10px 12px;
    margin-bottom: 0;
}
.booking-custom-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    width: 100%;
}
.booking-toolbar-center {
    flex: 0 0 auto;
}
.booking-toolbar-center-label {
    color: #fff;
    font-size: 1rem;
    font-weight: 600;
    padding: 0 4px;
}
.booking-toolbar-group {
    display: flex;
    align-items: center;
    gap: 6px;
}
.booking-toolbar-group .booking-toolbar-btn {
    background: #fff;
    border: 1px solid rgba(255,255,255,0.5);
    color: #06a7e1;
    border-radius: 50%;
    width: 32px;
    height: 32px;
    padding: 0;
    font-size: 1.1rem;
    line-height: 1;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.booking-toolbar-group .booking-toolbar-btn:hover {
    background: rgba(255, 255, 255, 0.9);
    color: #06a7e1;
}
.booking-toolbar-group .booking-toolbar-label {
    color: #fff;
    font-size: 1.1rem;
    font-weight: 600;
    text-transform: uppercase;
    min-width: 4ch;
    text-align: center;
}
/* Hide FullCalendar’s default toolbar when using custom header */
.booking-calendar-container .fc-header-toolbar {
    display: none;
}
.booking-calendar-container .fc-col-header {
    background: #1f2933;
}
.booking-calendar-container .fc-col-header-cell {
    padding: 8px 4px;
}
.booking-calendar-container .fc-col-header-cell-cushion {
    font-weight: 600;
    color: #7dd3fc;
    font-size: 0.9rem;
}
.booking-calendar-container .fc-timegrid-axis {
    background: #252525;
}
/* Ensure time grid scrolls so 00:00–23:00 are all reachable */
.booking-calendar-container .fc-scrollgrid-section-body > * {
    overflow-y: auto;
}
.booking-calendar-container .fc-timegrid-body {
    min-height: 0;
}

.text-white p {
    color: #fff;
}
.modal-footer .booking-btn {
    margin-left: 10px;
}
.booking-calendar-error {
    display: none;
}
@media (max-width: 768px) {
    .booking-wrapper {
        flex-direction: column;
    }
    .booking-sidebar {
        width: 100%;
        min-width: 100%;
        border-right: none;
        border-bottom: 1px solid #2d2d2d;
    }
    .booking-form .booking-form-row {
        grid-template-columns: 1fr;
    }
}
</style>
@endpush

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/locales-all.global.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    /* Prevent shake: use one consistent scrollbar-width padding. Capture width before modal opens, then in didOpen overwrite body padding (so we replace SweetAlert2's padding with our value, no double padding). */
    function getScrollbarWidth() {
        return window.innerWidth - document.documentElement.clientWidth;
    }
    var _scrollbarWidth = 0;
    var bookingSwal = Swal.mixin({
        didOpen: function() {
            var w = _scrollbarWidth > 0 ? _scrollbarWidth : getScrollbarWidth();
            document.body.style.paddingRight = w + 'px';
        },
        didClose: function() {
            document.body.style.paddingRight = '';
        }
    });
    var _realFire = bookingSwal.fire.bind(bookingSwal);
    bookingSwal.fire = function(opts) {
        _scrollbarWidth = getScrollbarWidth();
        return _realFire(opts);
    };

    const calendarDataUrl = '{{ route("appointments.book.calendar-data", ["username" => $professional->username]) }}';
    const storeUrl = '{{ route("appointments.store") }}';
    const externalStoreUrl = '{{ route("appointments.store.external") }}';
    const availabilityStoreUrl = '{{ route("service-availabilities.store") }}';
    const availabilityStoreWithRepeatUrl = '{{ route("service-availabilities.store-with-repeat") }}';
    const availabilityDestroyUrlTemplate = '{{ route("service-availabilities.destroy", ["serviceAvailability" => "__ID__"]) }}';
    const loginUrl = '{{ route("web.login") }}';
    const returnUrl = '{{ url()->current() }}';
    @php
        // Always derive from auth + page professional so plus button shows for own calendar (e.g. username "AC PT" = cadelano)
        $isServiceOwner = Auth::check() && (
            (int) Auth::id() === (int) $professional->id
            || (Auth::user()->username !== null && trim((string) Auth::user()->username) !== '' && Auth::user()->username === $professional->username)
        );
        $bookingDebug = [
            'logged_in' => Auth::check(),
            'auth_id' => Auth::check() ? Auth::id() : null,
            'auth_username' => Auth::check() ? (Auth::user()->username ?? null) : null,
            'auth_email' => Auth::check() ? Auth::user()->email : null,
            'professional_id' => $professional->id,
            'professional_username' => $professional->username,
            'url_username' => request()->route('username'),
            'isServiceOwner' => $isServiceOwner,
            'match_by_id' => Auth::check() ? ((int) Auth::id() === (int) $professional->id) : false,
            'match_by_username' => Auth::check() && Auth::user()->username && $professional->username ? (Auth::user()->username === $professional->username) : false,
        ];
    @endphp
    const isServiceOwner = @json($isServiceOwner);
    const bookingDebug = @json($bookingDebug);
    const webTranslations = {
        loginRequired: @json(__('web.booking.login_required')),
        loginRequiredText: @json(__('web.booking.login_required_text')),
        emailUnverified: @json(__('web.booking.email_unverified')),
        emailUnverifiedText: @json(__('web.booking.email_unverified_text')),
        verifyEmailCta: @json(__('web.booking.verify_email_cta')),
        yourBooking: @json(__('web.booking.your_booking')),
        yourRequest: @json(__('web.booking.your_request')),
        yourSlotTitle: @json(__('web.booking.your_slot_title')),
        yourSlotText: @json(__('web.booking.your_slot_text')),
        submitting: @json(__('web.booking.submitting')),
        addSlot: @json(__('web.booking.add_slot')),
        configureSlot: @json(__('web.booking.configure_slot')),
        externalAppointment: @json(__('web.booking.external_appointment')),
        duration: @json(__('web.booking.duration')),
        thirtyMinutes: @json(__('web.booking.thirty_minutes')),
        oneHour: @json(__('web.booking.one_hour')),
        halfHourOption: @json(__('web.booking.half_hour_option')),
        firstHalf: @json(__('web.booking.first_half')),
        secondHalf: @json(__('web.booking.second_half')),
        both: @json(__('web.booking.both')),
        repeat: @json(__('web.booking.repeat')),
        noRepeat: @json(__('web.booking.no_repeat')),
        daily: @json(__('web.booking.daily')),
        weekly: @json(__('web.booking.weekly')),
        untilDateMax: @json(__('web.booking.until_date_max')),
        save: @json(__('web.booking.save')),
        noAvailableOption: @json(__('web.booking.no_available_option')),
        selectedSlotNotAvailable: @json(__('web.booking.selected_slot_not_available')),
        availableSlot: @json(__('web.booking.available_slot')),
        slotActionUnavailable: @json(__('web.booking.slot_action_unavailable')),
        slotActionUnavailableText: @json(__('web.booking.slot_action_unavailable_text')),
        deleteSlot: @json(__('web.booking.delete_slot')),
        slotDeleted: @json(__('web.booking.slot_deleted')),
        availabilityDeleted: @json(__('web.booking.availability_deleted')),
        couldNotDeleteSlot: @json(__('web.booking.could_not_delete_slot')),
        error: @json(__('web.booking.error')),
        close: @json(__('web.booking.close')),
        cancelButton: @json(__('web.booking.cancel')),
        ok: @json(__('web.booking.ok')),
        confirmLabel: @json(__('web.booking.confirm')),
        date: @json(__('web.booking.date')),
        time: @json(__('web.booking.time')),
        booked: @json(__('web.booking.booked')),
        waiting: @json(__('web.booking.waiting')),
        selectServiceSwalTitle: @json(__('web.booking.select_service_swal_title')),
        selectServiceSwalText: @json(__('web.booking.select_service_swal_text')),
        slotUnavailableTitle: @json(__('web.booking.slot_unavailable_title')),
        slotUnavailableText: @json(__('web.booking.slot_unavailable_text')),
        slotStatusBooked: @json(__('web.booking.slot_status_booked')),
        slotStatusWaiting: @json(__('web.booking.slot_status_waiting')),
        slotStatusUnknown: @json(__('web.booking.slot_status_unknown')),
        invalidSelectionTitle: @json(__('web.booking.invalid_selection_title')),
        invalidSelectionText: @json(__('web.booking.invalid_selection_text')),
        unableLoadSlots: @json(__('web.booking.unable_load_slots')),
        unableLoadSlotsRetry: @json(__('web.booking.unable_load_slots_retry')),
        noSlotsThisWeek: @json(__('web.booking.no_slots_this_week')),
        eventAvailable: @json(__('web.booking.event_available')),
        externalAppointmentCreated: @json(__('web.booking.external_appointment_created')),
        slotsAdded: @json(__('web.booking.slots_added')),
        slotAdded: @json(__('web.booking.slot_added')),
        externalSlotBooked: @json(__('web.booking.external_slot_booked')),
        calendarUpdatedSuccess: @json(__('web.booking.calendar_updated_success')),
        couldNotSaveSlot: @json(__('web.booking.could_not_save_slot')),
        bookingSubmittedTitle: @json(__('web.booking.booking_submitted_title')),
        bookingSuccessDefault: @json(__('web.booking.booking_success_default')),
        bookingSuccessFollowup: @json(__('web.booking.booking_success_followup')),
        failedSubmitBooking: @json(__('web.booking.failed_submit_booking')),
        errorTryAgain: @json(__('web.booking.error_try_again')),
        oneHourSuffix: @json(__('web.booking.one_hour_suffix')),
        addSlotTitle: @json(__('web.booking.add_slot_title')),
        statusConfirmed: @json(__('web.booking.status_confirmed')),
        statusPending: @json(__('web.booking.status_pending')),
        confirmAppointmentTitle: @json(__('web.booking.confirm_appointment')),
        confirmPendingAppointmentPrompt: @json(__('web.booking.confirm_pending_appointment_prompt')),
        confirmAppointmentSuccess: @json(__('web.booking.confirm_appointment_success')),
        confirmAppointmentFailed: @json(__('web.booking.confirm_appointment_failed')),
        rejectAppointment: @json(__('web.booking.reject_appointment')),
        rejectPendingAppointmentPrompt: @json(__('web.booking.reject_pending_appointment_prompt')),
        rejectAppointmentSuccess: @json(__('web.booking.reject_appointment_success')),
        rejectAppointmentFailed: @json(__('web.booking.reject_appointment_failed')),
        endTime: @json(__('web.booking.end_time')),
        multiHourHint: @json(__('web.booking.multi_hour_hint')),
        timezoneLabel: @json(__('web.booking.timezone_label', ['tz' => config('app.timezone')])),
        completeProfileCta: @json(__('web.booking.complete_profile_cta')),
        profileIncompleteHint: @json(__('web.booking.profile_incomplete_hint')),
    };
    const customerProfileUrl = @json(route('customer.profile'));
    const verifyEmailUrl = @json(route('verification.notice'));
    const appointmentsIndexUrl = @json(route('appointments.index'));
    const serviceStorageKey = 'fitscout_selected_service_' + @json($professional->username);
    const singleServiceId = @json($professional->services->count() === 1 ? (string) $professional->services->first()->id : null);
    const appTimezone = @json(config('app.timezone'));

    console.log('[Booking] Debug:', bookingDebug);
    console.log('[Booking] isServiceOwner =', isServiceOwner, '(plus button should', isServiceOwner ? 'show)' : 'be hidden)');

    // Detect current language from app locale
    function getCurrentGoogleLanguage() {
        const locale = (document.documentElement.getAttribute('lang') || 'en').toLowerCase();
        return locale === 'it' ? 'it' : 'en';
    }

    function getCalendarLocale() {
        if (typeof window._bookingCalendarLocale === 'string') return window._bookingCalendarLocale;
        const lang = getCurrentGoogleLanguage();
        return (lang === 'it') ? 'it' : 'en';
    }
    function setBookingCalendarLocale(locale) {
        window._bookingCalendarLocale = locale;
    }
    function bookingDateLocaleTag() {
        return getCalendarLocale() === 'it' ? 'it-IT' : 'en-GB';
    }
    function escapeBookingHtml(str) {
        if (str == null || str === '') return '';
        var d = document.createElement('div');
        d.textContent = str;
        return d.innerHTML;
    }
    function slotStatusPhraseForSwal(eventTitle) {
        var t = (eventTitle || '').trim();
        var tl = t.toLowerCase();
        if (tl === 'booked' || t === 'Prenotato' || t === webTranslations.yourBooking) return webTranslations.slotStatusBooked;
        if (tl === 'waiting' || t === 'In attesa' || t === webTranslations.yourRequest) return webTranslations.slotStatusWaiting;
        return webTranslations.slotStatusUnknown;
    }
    function formatSlotStatusLabel(status, eventTitle) {
        var s = (status || '').toLowerCase();
        if (s === 'confirmed') return webTranslations.statusConfirmed;
        if (s === 'pending') return webTranslations.statusPending;
        var t = (eventTitle || '').trim();
        var tl = t.toLowerCase();
        if (tl === 'booked' || t === 'Prenotato') return webTranslations.booked;
        if (tl === 'waiting' || t === 'In attesa') return webTranslations.waiting;
        return status || eventTitle || '—';
    }
    function isWaitingSlotTitle(title) {
        var t = (title || '').trim();
        return t === 'Waiting' || t === 'In attesa';
    }

    @php
        $authUser = Auth::user();
        $bookingUserData = $authUser ? [
            'name' => $authUser->name,
            'surname' => $authUser->surname,
            'email' => $authUser->email,
            'phone' => $authUser->profile?->phone ?? '',
            'date_of_birth' => $authUser->profile?->date_of_birth?->format('Y-m-d') ?? '',
            'email_verified' => (bool) $authUser->hasVerifiedEmail(),
        ] : null;
    @endphp
    const bookingUser = @json($bookingUserData);

    let selectedServiceId = null;
    let selectedDate = null;
    let selectedTime = null;
    let selectedTimeDisplay = null;
    let selectedDurationMinutes = 30;
    let calendar = null;
    let slotModalAppointmentId = null;
    let slotModalCanReject = false;
    // Hoisted so add-slot Save (outside initCalendar) can refresh + cells after refetch.
    let refreshOwnerSlotLanes = function() {};

    const serviceSelect = document.getElementById('service-select');
    const calendarContainer = document.getElementById('calendar-container');
    const calendarNoService = document.getElementById('calendar-no-service');

    function getCalendarDataUrl() {
        return calendarDataUrl;
    }

    /** Refetch calendar events and wait until FullCalendar applies them, then refresh + lanes. */
    function reloadCalendarAfterSlotChange() {
        return new Promise(function(resolve) {
            if (!calendar) {
                resolve();
                return;
            }
            var settled = false;
            function finish() {
                if (settled) return;
                settled = true;
                try { calendar.off('eventsSet', onEventsSet); } catch (e) {}
                try { refreshOwnerSlotLanes(); } catch (e) {}
                // Second pass after layout so newly mounted events are visible in getEvents().
                setTimeout(function() {
                    try { refreshOwnerSlotLanes(); } catch (e2) {}
                    resolve();
                }, 80);
            }
            function onEventsSet() {
                finish();
            }
            calendar.on('eventsSet', onEventsSet);
            calendar.refetchEvents();
            // Safety timeout if eventsSet never fires (empty cache / aborted fetch).
            setTimeout(finish, 1500);
        });
    }

    function persistSelectedService(id) {
        try {
            if (id) localStorage.setItem(serviceStorageKey, String(id));
            else localStorage.removeItem(serviceStorageKey);
        } catch (e) {}
        try {
            var url = new URL(window.location.href);
            if (id) url.searchParams.set('service', String(id));
            else url.searchParams.delete('service');
            window.history.replaceState({}, '', url.toString());
        } catch (e) {}
    }

    function resolveInitialServiceId() {
        var params = new URLSearchParams(window.location.search);
        var fromQuery = params.get('service');
        if (fromQuery && serviceSelect.querySelector('option[value="' + fromQuery + '"]')) return fromQuery;
        try {
            var fromStore = localStorage.getItem(serviceStorageKey);
            if (fromStore && serviceSelect.querySelector('option[value="' + fromStore + '"]')) return fromStore;
        } catch (e) {}
        if (singleServiceId && serviceSelect.querySelector('option[value="' + singleServiceId + '"]')) return singleServiceId;
        return null;
    }

    function applyServiceSelection(id, opts) {
        opts = opts || {};
        selectedServiceId = id || null;
        if (serviceSelect.value !== (selectedServiceId || '')) {
            serviceSelect.value = selectedServiceId || '';
        }
        if (!opts.skipPersist) persistSelectedService(selectedServiceId);
        var errEl = document.getElementById('calendar-error');
        if (errEl) errEl.style.display = 'none';
        var headerPlaceholder = document.getElementById('calendar-header-placeholder');
        if (selectedServiceId) {
            calendarNoService.style.display = 'none';
            calendarContainer.style.display = 'block';
            if (calendar) {
                calendar.refetchEvents();
                if (headerPlaceholder) headerPlaceholder.style.display = 'block';
            } else {
                initCalendar();
            }
        } else {
            calendarContainer.style.display = 'none';
            calendarNoService.style.display = 'block';
            if (headerPlaceholder) headerPlaceholder.style.display = 'none';
            if (calendar) {
                calendar.removeAllEvents();
            }
        }
        selectedDate = null;
        selectedTime = null;
    }

    serviceSelect.addEventListener('change', function() {
        applyServiceSelection(this.value || null);
    });

    function hideAppointmentDetailsModal() {
        var modalEl = document.getElementById('appointment-details-modal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            var inst = bootstrap.Modal.getInstance(modalEl);
            if (inst) inst.hide();
        }
        slotModalAppointmentId = null;
        slotModalCanReject = false;
        var confirmBtn = document.getElementById('slot-modal-btn-confirm');
        var rejectBtn = document.getElementById('slot-modal-btn-reject');
        if (confirmBtn) confirmBtn.style.display = 'none';
        if (rejectBtn) rejectBtn.style.display = 'none';
        if (calendar) calendar.refetchEvents();
    }

    var slotModalConfirmBtn = document.getElementById('slot-modal-btn-confirm');
    if (slotModalConfirmBtn) {
        slotModalConfirmBtn.addEventListener('click', function() {
            if (!slotModalAppointmentId) {
                return;
            }
            bookingSwal.fire({
                icon: 'question',
                title: webTranslations.confirmAppointmentTitle,
                text: webTranslations.confirmPendingAppointmentPrompt,
                showCancelButton: true,
                confirmButtonText: webTranslations.confirmLabel,
                cancelButtonText: webTranslations.cancelButton,
                confirmButtonColor: '#00b3f1',
                cancelButtonColor: '#6b7280',
            }).then(function(res) {
                if (!res.isConfirmed) {
                    return;
                }
                slotModalConfirmBtn.disabled = true;
                fetch('/appointments/' + slotModalAppointmentId + '/confirm', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({}),
                })
                    .then(function(response) {
                        return response.json().then(function(data) {
                            return { response: response, data: data };
                        });
                    })
                    .then(function(result) {
                        slotModalConfirmBtn.disabled = false;
                        if (result.response.ok && result.data.success) {
                            hideAppointmentDetailsModal();
                            bookingSwal.fire({
                                icon: 'success',
                                title: webTranslations.ok,
                                text: result.data.message || webTranslations.confirmAppointmentSuccess,
                                confirmButtonText: webTranslations.ok,
                                confirmButtonColor: '#00b3f1',
                            });
                        } else {
                            bookingSwal.fire({
                                icon: 'error',
                                title: webTranslations.error,
                                text: (result.data && result.data.error) || webTranslations.confirmAppointmentFailed,
                                confirmButtonText: webTranslations.ok,
                                confirmButtonColor: '#00b3f1',
                            });
                        }
                    })
                    .catch(function() {
                        slotModalConfirmBtn.disabled = false;
                        bookingSwal.fire({
                            icon: 'error',
                            title: webTranslations.error,
                            text: webTranslations.errorTryAgain,
                            confirmButtonText: webTranslations.ok,
                            confirmButtonColor: '#00b3f1',
                        });
                    });
            });
        });
    }

    var slotModalRejectBtn = document.getElementById('slot-modal-btn-reject');
    if (slotModalRejectBtn) {
        slotModalRejectBtn.addEventListener('click', function() {
            if (!slotModalAppointmentId) return;
            bookingSwal.fire({
                icon: 'warning',
                title: webTranslations.rejectAppointment,
                text: webTranslations.rejectPendingAppointmentPrompt,
                showCancelButton: true,
                confirmButtonText: webTranslations.rejectAppointment,
                cancelButtonText: webTranslations.cancelButton,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6b7280',
            }).then(function(res) {
                if (!res.isConfirmed) return;
                slotModalRejectBtn.disabled = true;
                fetch('/appointments/' + slotModalAppointmentId + '/cancel-professional', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ cancellation_reason: null }),
                })
                    .then(function(response) {
                        return response.json().then(function(data) {
                            return { response: response, data: data };
                        });
                    })
                    .then(function(result) {
                        slotModalRejectBtn.disabled = false;
                        if (result.response.ok && result.data.success) {
                            hideAppointmentDetailsModal();
                            bookingSwal.fire({
                                icon: 'success',
                                title: webTranslations.ok,
                                text: result.data.message || webTranslations.rejectAppointmentSuccess,
                                confirmButtonText: webTranslations.ok,
                                confirmButtonColor: '#00b3f1',
                            });
                        } else {
                            bookingSwal.fire({
                                icon: 'error',
                                title: webTranslations.error,
                                text: (result.data && result.data.error) || webTranslations.rejectAppointmentFailed,
                                confirmButtonText: webTranslations.ok,
                                confirmButtonColor: '#00b3f1',
                            });
                        }
                    })
                    .catch(function() {
                        slotModalRejectBtn.disabled = false;
                        bookingSwal.fire({
                            icon: 'error',
                            title: webTranslations.error,
                            text: webTranslations.errorTryAgain,
                            confirmButtonText: webTranslations.ok,
                            confirmButtonColor: '#00b3f1',
                        });
                    });
            });
        });
    }

    function initCalendar() {
        if (calendar) {
            calendar.destroy();
            calendar = null;
        }
        if (!selectedServiceId) {
            calendarNoService.style.display = 'block';
            calendarContainer.style.display = 'none';
            return;
        }
        calendarNoService.style.display = 'none';
        calendarContainer.style.display = 'block';

        setBookingCalendarLocale(getCalendarLocale());
        console.log('[Booking] initCalendar: selectedServiceId =', selectedServiceId, 'isServiceOwner =', isServiceOwner);
        var calendarHeaderPlaceholder = document.getElementById('calendar-header-placeholder');

        /* Event-aware plus buttons: hide invalid options based on existing availability */
        function updateSlotLaneCells() {
            if (!calendar || !isServiceOwner || !calendarContainer) return;
            var view = calendar.view;
            if (!view || !view.activeStart) return;
            var weekStart = new Date(view.activeStart.getFullYear(), view.activeStart.getMonth(), view.activeStart.getDate());
            var today = new Date();
            today.setHours(0, 0, 0, 0);
            var rangeStart = new Date(weekStart);
            var rangeEnd = new Date(weekStart);
            rangeEnd.setDate(rangeEnd.getDate() + 7);
            var events = calendar.getEvents();
            var rows = calendarContainer.querySelectorAll('.booking-slot-plus-row');
            var now = new Date();
            for (var rowIdx = 0; rowIdx < rows.length; rowIdx++) {
                // Rows start at 00:00 when slotMinTime is midnight
                var hour = rowIdx;
                if (hour > 23) break;
                var timeFirst = String(hour).padStart(2, '0') + ':00';
                var timeSecond = String(hour).padStart(2, '0') + ':30';
                var endHour = hour + 1;
                var endTime1h = (endHour >= 24 ? '23:59' : String(endHour).padStart(2, '0') + ':00');
                var cells = rows[rowIdx].querySelectorAll('.booking-slot-plus-cell');
                for (var c = 0; c < cells.length && c < 7; c++) {
                    var cellDay = new Date(weekStart.getFullYear(), weekStart.getMonth(), weekStart.getDate() + c);
                    cellDay.setHours(0, 0, 0, 0);
                    var dateStr = cellDay.getFullYear() + '-' + String(cellDay.getMonth() + 1).padStart(2, '0') + '-' + String(cellDay.getDate()).padStart(2, '0');
                    var seg1Start = new Date(dateStr + 'T' + timeFirst);
                    var seg1End = new Date(dateStr + 'T' + timeSecond);
                    var seg2Start = new Date(dateStr + 'T' + timeSecond);
                    var seg2End = (endHour >= 24) ? new Date(dateStr + 'T23:59:59') : new Date(dateStr + 'T' + endTime1h);
                    var firstCovered = false, secondCovered = false, fullCovered = false;
                    for (var e = 0; e < events.length; e++) {
                        var ev = events[e];
                        var es = ev.start, ee = ev.end;
                        if (es.getFullYear() !== cellDay.getFullYear() || es.getMonth() !== cellDay.getMonth() || es.getDate() !== cellDay.getDate()) continue;
                        var durMs = ee - es;
                        if (durMs >= 55 * 60 * 1000) {
                            if (es <= seg1Start && ee >= seg2End) fullCovered = true;
                        }
                        if (es < seg1End && ee > seg1Start) firstCovered = true;
                        if (es < seg2End && ee > seg2Start) secondCovered = true;
                    }
                    var html = '';
                    var hourIsPast = seg1Start.getTime() <= now.getTime();
                    // Occupied hours: clear the lane so the blue Available event is visible (no opaque + cover).
                    if (fullCovered || firstCovered || secondCovered) {
                        html = '<span class="booking-slot-placeholder" style="background:transparent;border:none;"></span>';
                    } else if (cellDay < today || hourIsPast) {
                        html = '<span class="booking-slot-placeholder"></span>';
                    } else {
                        html = '<span class="booking-slot-plus" ' +
                            'data-slot-time="' + timeFirst + '" ' +
                            'data-slot-time-second="' + timeSecond + '" ' +
                            'data-slot-end-1h="' + endTime1h + '" ' +
                            'data-column="' + c + '" ' +
                            'data-allow-first="' + (!firstCovered ? '1' : '0') + '" ' +
                            'data-allow-second="' + (!secondCovered ? '1' : '0') + '" ' +
                            'role="button" tabindex="0" title="' + webTranslations.addSlotTitle + '">+</span>';
                    }
                    cells[c].innerHTML = html;
                }
            }
        }
        refreshOwnerSlotLanes = updateSlotLaneCells;
        calendar = new FullCalendar.Calendar(calendarContainer, {
            initialView: 'timeGridWeek',
            locale: getCalendarLocale(),
            firstDay: 1, // start week on Monday
            headerToolbar: false,
            nowIndicator: true,
            slotMinTime: '00:00:00',
            slotMaxTime: '24:00:00',
            slotDuration: '01:00:00', /* hourly rows; 30-min slots added via + (max 2 per hour) */
            contentHeight: 747,
            slotLabelFormat: {
                hour: '2-digit',
                minute: '2-digit',
                hour12: false,
                // Avoid hourCycle h24 which renders midnight as 24:00 in some locales.
                hourCycle: 'h23'
            },
            slotLabelContent: function(arg) {
                var d = arg.date;
                var h = d.getHours();
                var m = d.getMinutes();
                // Always show clean 00:00–23:00 labels (never 24:00).
                return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0');
            },
            slotLaneContent: function(arg) {
                if (!isServiceOwner) return '';
                var slotDate = arg.date;
                var slotTime = String(slotDate.getHours()).padStart(2, '0') + ':' + String(slotDate.getMinutes()).padStart(2, '0');
                var today = new Date();
                today.setHours(0, 0, 0, 0);
                var now = new Date();
                /* Use view's visible week start (Monday) when available so plus buttons match displayed columns after week switch */
                var weekStart;
                if (calendar && calendar.view && calendar.view.activeStart) {
                    var as = calendar.view.activeStart;
                    weekStart = new Date(as.getFullYear(), as.getMonth(), as.getDate());
                } else {
                    var d = new Date(slotDate.getFullYear(), slotDate.getMonth(), slotDate.getDate());
                    var dayOfWeek = d.getDay();
                    var daysFromMonday = (dayOfWeek === 0) ? 6 : dayOfWeek - 1;
                    d.setDate(d.getDate() - daysFromMonday);
                    weekStart = d;
                }
                /* First half = HH:00, second half = HH:30 */
                var parts = slotTime.split(':');
                var hour = parseInt(parts[0], 10);
                var timeFirst = slotTime;
                var timeSecond = String(hour).padStart(2, '0') + ':30';
                var html = '<div class="booking-slot-plus-row">';
                for (var c = 0; c < 7; c++) {
                    var cellDay = new Date(weekStart.getFullYear(), weekStart.getMonth(), weekStart.getDate() + c);
                    cellDay.setHours(0, 0, 0, 0);
                    var dateStr = cellDay.getFullYear() + '-' + String(cellDay.getMonth() + 1).padStart(2, '0') + '-' + String(cellDay.getDate()).padStart(2, '0');
                    var slotStartDt = new Date(dateStr + 'T' + timeFirst);
                    var isPastDay = cellDay < today;
                    var isPastHour = slotStartDt.getTime() <= now.getTime();
                    html += '<div class="booking-slot-plus-cell">';
                    if (isPastDay || isPastHour) {
                        html += '<span class="booking-slot-placeholder"></span>';
                    } else {
                        var endHour = (hour + 1);
                        var endTime1h = (endHour >= 24 ? '23:59' : String(endHour).padStart(2, '0') + ':00');
                        html += '<span class="booking-slot-plus" ' +
                            'data-slot-time="' + timeFirst + '" ' +
                            'data-slot-time-second="' + timeSecond + '" ' +
                            'data-slot-end-1h="' + endTime1h + '" ' +
                            'data-column="' + c + '" ' +
                            'data-allow-first="1" data-allow-second="1" ' +
                            'role="button" tabindex="0" title="' + webTranslations.addSlotTitle + '">+</span>';
                    }
                    html += '</div>';
                }
                html += '</div>';
                return { html: html };
            },
            /* Per-column day header: EN = Sun/Mon…, IT = Dom/Lun… (week starts Monday) */
            dayHeaderContent: function(arg) {
                var d = arg && arg.date;
                if (!d || typeof d.getDay !== 'function') return (arg && arg.text) ? arg.text : '';
                var dayOfWeek = d.getDay();
                var dayNum = d.getDate();
                var locale = getCalendarLocale();
                var namesEn = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
                var namesIt = ['Dom','Lun','Mar','Mer','Gio','Ven','Sab'];
                var names = (locale === 'it') ? namesIt : namesEn;
                return names[dayOfWeek] + ' ' + String(dayNum).padStart(2, '0');
            },
            datesSet: function(arg) {
                if (window._bookingHeaderUpdate) window._bookingHeaderUpdate(arg.start, arg.end);
                /* Debug: log visible range every time week/month changes */
                var startStr = arg.start ? (arg.start.getFullYear() + '-' + String(arg.start.getMonth() + 1).padStart(2, '0') + '-' + String(arg.start.getDate()).padStart(2, '0')) : '';
                var endStr = arg.end ? (arg.end.getFullYear() + '-' + String(arg.end.getMonth() + 1).padStart(2, '0') + '-' + String(arg.end.getDate()).padStart(2, '0')) : '';
                var viewStart = (calendar && calendar.view && calendar.view.activeStart) ? (calendar.view.activeStart.getFullYear() + '-' + String(calendar.view.activeStart.getMonth() + 1).padStart(2, '0') + '-' + String(calendar.view.activeStart.getDate()).padStart(2, '0')) : 'n/a';
                console.log('[Booking] datesSet (week switched): visible start =', startStr, 'end =', endStr, 'view.activeStart =', viewStart, 'isServiceOwner =', isServiceOwner);
                /* After week navigation, re-render so slot lanes (plus buttons) use the new week.
                 * Note: Removed explicit calendar.render() to fix Point 9 duplication - changeView
                 * and FullCalendar's internal flow already trigger re-render; extra render caused
                 * slotLabelContent/dayHeaderContent/eventContent to duplicate (e.g. "01:0001:00").
                 * If plus buttons misalign after week switch, consider a targeted update instead. */
                if (calendar && isServiceOwner && !window._bookingDatesSetRendering) {
                    window._bookingDatesSetRendering = true;
                    setTimeout(function() {
                        try {
                            if (typeof updateSlotLaneCells === 'function') {
                                updateSlotLaneCells();
                            }
                        } finally {
                            window._bookingDatesSetRendering = false;
                        }
                    }, 0);
                }
            },
            eventContent: function(arg) {
                var start = arg.event.start;
                var h = start.getHours();
                var m = start.getMinutes();
                return h.toString().padStart(2, '0') + ':' + m.toString().padStart(2, '0');
            },
            eventsSet: function() {
                if (isServiceOwner) {
                    setTimeout(function() { refreshOwnerSlotLanes(); }, 0);
                }
            },
            eventClassNames: function(arg) {
                var start = arg.event.start;
                var end = arg.event.end;
                var durationMs = end - start;
                var is30Min = durationMs <= (30 * 60 * 1000) + 1000;
                if (!is30Min) return [];
                var m = start.getMinutes();
                if (m === 0) return ['fc-event-first-half'];
                if (m === 30) return ['fc-event-second-half'];
                return [];
            },
            eventDidMount: function(arg) {
                var start = arg.event.start;
                var end = arg.event.end;
                var durationMs = end - start;
                var is30Min = durationMs <= (30 * 60 * 1000) + 1000;
                if (!is30Min) return;
                var m = start.getMinutes();
                var harness = arg.el.closest('.fc-timegrid-event-harness');
                if (!harness) return;
                if (m === 0) harness.classList.add('fc-harness-first-half');
                else if (m === 30) harness.classList.add('fc-harness-second-half');
                var container = document.getElementById('calendar-container');
                var colEvents = harness.closest('.fc-timegrid-col-events');
                if (!colEvents) return;
                var hourIndex = start.getHours(); // slotMinTime is 00:00
                var row = null;
                var axisSlots = container.querySelectorAll('.fc-timegrid-axis .fc-timegrid-slot');
                if (axisSlots.length > hourIndex) {
                    var axisSlot = axisSlots[hourIndex];
                    row = axisSlot ? axisSlot.closest('tr') : null;
                }
                if (!row) {
                    var rows = container.querySelectorAll('.fc-timegrid-slots tbody tr');
                    row = rows[hourIndex] || null;
                }
                if (row) {
                    var rowRect = row.getBoundingClientRect();
                    var colRect = colEvents.getBoundingClientRect();
                    var top = rowRect.top - colRect.top + colEvents.scrollTop;
                    var height = rowRect.height;
                    harness.style.top = top + 'px';
                    harness.style.height = height + 'px';
                } else {
                    var slotHeight = 32;
                    var firstSlot = container.querySelector('.fc-timegrid-slot');
                    if (firstSlot) slotHeight = firstSlot.offsetHeight || 32;
                    harness.style.top = (hourIndex * slotHeight) + 'px';
                    harness.style.height = slotHeight + 'px';
                }
            },
            allDaySlot: false,
            eventOrder: 'eventOrder',
            validRange: {
                start: (function() {
                    const d = new Date();
                    d.setFullYear(d.getFullYear() - 1);
                    return d.toISOString().split('T')[0];
                })(),
                end: (function() {
                    const d = new Date();
                    d.setFullYear(d.getFullYear() + 1);
                    return d.toISOString().split('T')[0];
                })()
            },
            events: function(fetchInfo, successCallback, failureCallback) {
                var errEl = document.getElementById('calendar-error');
                if (errEl) errEl.style.display = 'none';
                if (!selectedServiceId) {
                    successCallback([]);
                    return;
                }
                var url = getCalendarDataUrl() + '?service_id=' + encodeURIComponent(selectedServiceId) + '&start=' + encodeURIComponent(fetchInfo.startStr) + '&end=' + encodeURIComponent(fetchInfo.endStr);
                if (isServiceOwner) url += '&as_owner=1';
                fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(function(response) {
                        return response.json().then(function(data) {
                            if (!response.ok) {
                                var msg = (data && (data.error || data.message)) || webTranslations.unableLoadSlots;
                                if (errEl) {
                                    errEl.textContent = msg;
                                    errEl.style.display = 'block';
                                }
                                successCallback([]);
                                return;
                            }
                            if (data.error || (data.message && !data.events)) {
                                if (errEl) {
                                    errEl.textContent = data.error || data.message || webTranslations.unableLoadSlots;
                                    errEl.style.display = 'block';
                                }
                                successCallback([]);
                                return;
                            }
                            var events = (data.events || []).map(function(ev) {
                                var props = ev.extendedProps || {};
                                var dur = props.duration_minutes || 30;
                                return {
                                    title: ev.title || webTranslations.eventAvailable,
                                    start: ev.start,
                                    end: ev.end,
                                    backgroundColor: ev.color || ev.backgroundColor || '#00b3f1',
                                    borderColor: ev.color || ev.borderColor || ev.backgroundColor || '#00b3f1',
                                    extendedProps: props,
                                    eventOrder: dur === 60 ? 0 : 1
                                };
                            });
                            if (events.length === 0 && errEl) {
                                errEl.textContent = webTranslations.noSlotsThisWeek;
                                errEl.style.display = 'block';
                                errEl.style.color = '#9ca3af';
                                errEl.style.background = 'rgba(156, 163, 175, 0.15)';
                                errEl.style.borderColor = '#6b7280';
                            }
                            successCallback(events);
                            if (isServiceOwner) {
                                setTimeout(function() { refreshOwnerSlotLanes(); }, 50);
                            }
                        });
                    })
                    .catch(function(err) {
                        console.error('Error loading calendar:', err);
                        if (errEl) {
                            errEl.textContent = webTranslations.unableLoadSlotsRetry;
                            errEl.style.display = 'block';
                        }
                        successCallback([]);
                    });
            },
            eventClick: function(info) {
                info.jsEvent.preventDefault();
                const props = info.event.extendedProps || {};
                var evTitleTrim = (info.event.title || '').trim();
                if (props.google_event || props.source === 'google_calendar') {
                    return;
                }
                var isBookedOrWaiting = (props.bookable === false)
                    || (props.status === 'confirmed' || props.status === 'pending')
                    || props.is_own_booking
                    || ['Booked', 'Waiting', 'Prenotato', 'In attesa', webTranslations.yourBooking, webTranslations.yourRequest].indexOf(evTitleTrim) !== -1;
                if (isBookedOrWaiting) {
                    if (!isServiceOwner && props.is_own_booking) {
                        bookingSwal.fire({
                            icon: 'info',
                            title: webTranslations.yourSlotTitle,
                            text: webTranslations.yourSlotText,
                            confirmButtonText: webTranslations.ok,
                            confirmButtonColor: '#00b3f1'
                        });
                        return;
                    }
                    if (isServiceOwner) {
                        var modalEl = document.getElementById('appointment-details-modal');
                        if (modalEl) {
                            var dateLoc = bookingDateLocaleTag();
                            document.getElementById('slot-modal-service').textContent = props.service_title || '—';
                            document.getElementById('slot-modal-client').textContent = props.client_name || '—';
                            document.getElementById('slot-modal-email').textContent = props.client_email || '—';
                            document.getElementById('slot-modal-phone').textContent = props.client_phone || '—';
                            document.getElementById('slot-modal-date').textContent = props.date ? new Date(props.date + 'T12:00:00').toLocaleDateString(dateLoc, { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' }) : (info.event.start ? info.event.start.toLocaleDateString(dateLoc, { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' }) : '—');
                            document.getElementById('slot-modal-time').textContent = props.time || (info.event.start ? info.event.start.toLocaleTimeString(dateLoc, { hour: '2-digit', minute: '2-digit', hour12: false }) : '—');
                            var statusEl = document.getElementById('slot-modal-status');
                            statusEl.textContent = formatSlotStatusLabel(props.status, info.event.title);
                            statusEl.className = 'badge ' + (props.status === 'confirmed' ? 'bg-success' : ((props.status === 'pending' || isWaitingSlotTitle(info.event.title)) ? 'bg-warning text-dark' : 'bg-secondary'));
                            var confirmBtn = document.getElementById('slot-modal-btn-confirm');
                            var rejectBtn = document.getElementById('slot-modal-btn-reject');
                            var canConfirm = !!(props.appointment_id && (props.status === 'pending' || isWaitingSlotTitle(info.event.title)));
                            var canReject = !!(props.appointment_id && (props.status === 'pending' || props.status === 'confirmed' || isWaitingSlotTitle(info.event.title)));
                            slotModalAppointmentId = (canConfirm || canReject) ? props.appointment_id : null;
                            slotModalCanReject = canReject;
                            if (confirmBtn) {
                                confirmBtn.style.display = canConfirm ? '' : 'none';
                                confirmBtn.disabled = false;
                            }
                            if (rejectBtn) {
                                rejectBtn.style.display = canReject ? '' : 'none';
                                rejectBtn.disabled = false;
                            }
                            var modal = new bootstrap.Modal(modalEl);
                            modal.show();
                        }
                    } else {
                        bookingSwal.fire({
                            icon: 'info',
                            title: webTranslations.slotUnavailableTitle,
                            text: webTranslations.slotUnavailableText.replace(':status', slotStatusPhraseForSwal(info.event.title)),
                            confirmButtonText: webTranslations.ok,
                            confirmButtonColor: '#00b3f1'
                        });
                    }
                    return;
                }
                const slotStart = info.event.start;
                if (slotStart < new Date()) {
                    if (isServiceOwner) {
                        return;
                    }
                    bookingSwal.fire({
                        icon: 'error',
                        title: webTranslations.invalidSelectionTitle,
                        text: webTranslations.invalidSelectionText,
                        confirmButtonText: webTranslations.ok,
                        confirmButtonColor: '#00b3f1'
                    });
                    return;
                }
                selectedDate = props.date || info.event.startStr.slice(0, 10);
                selectedTime = props.time || info.event.startStr.slice(11, 16);
                selectedDurationMinutes = props.duration_minutes || 30;
                selectedTimeDisplay = (function() {
                    const d = info.event.start;
                    var t = d.toLocaleTimeString(bookingDateLocaleTag(), {
                        hour: '2-digit',
                        minute: '2-digit',
                        hour12: false
                    });
                    return (selectedDurationMinutes === 60) ? (t + webTranslations.oneHourSuffix) : t;
                })();
                if (isServiceOwner) {
                    showAvailabilitySlotActions(props);
                } else {
                    showBookingConfirmModal();
                }
            }
        });
        calendar.render();

        setTimeout(function() {
            var plusCount = calendarContainer.querySelectorAll('.booking-slot-plus').length;
            var placeholderCount = calendarContainer.querySelectorAll('.booking-slot-placeholder').length;
            console.log('[Booking] After render: .booking-slot-plus count =', plusCount, '.booking-slot-placeholder count =', placeholderCount, 'isServiceOwner =', isServiceOwner);
        }, 100);

        /* Custom toolbar: left [‹] MONTH [›] | center Mon 16 - Sun 22 | right [‹] YEAR [›] */
        var placeholder = document.getElementById('calendar-header-placeholder');
        placeholder.innerHTML = '';
        var toolbar = document.createElement('div');
        toolbar.className = 'booking-custom-toolbar';

        var monthGrp = document.createElement('div');
        monthGrp.className = 'booking-toolbar-group';
        monthGrp.innerHTML = '<button type="button" class="booking-toolbar-btn" id="booking-prev-month" aria-label="Previous month">‹</button><span id="booking-month-title" class="booking-toolbar-label"></span><button type="button" class="booking-toolbar-btn" id="booking-next-month" aria-label="Next month">›</button>';
        var centerGrp = document.createElement('div');
        centerGrp.className = 'booking-toolbar-group booking-toolbar-center';
        centerGrp.innerHTML = '<button type="button" class="booking-toolbar-btn" id="booking-prev-week" aria-label="Previous week">‹</button><span id="booking-week-range" class="booking-toolbar-center-label"></span><button type="button" class="booking-toolbar-btn" id="booking-next-week" aria-label="Next week">›</button>';
        var yearGrp = document.createElement('div');
        yearGrp.className = 'booking-toolbar-group';
        yearGrp.innerHTML = '<button type="button" class="booking-toolbar-btn" id="booking-prev-year" aria-label="Previous year">‹</button><span id="booking-year-title" class="booking-toolbar-label"></span><button type="button" class="booking-toolbar-btn" id="booking-next-year" aria-label="Next year">›</button>';

        toolbar.appendChild(monthGrp);
        toolbar.appendChild(centerGrp);
        toolbar.appendChild(yearGrp);
        placeholder.appendChild(toolbar);

        window._bookingHeaderUpdate = function(start, end) {
            var mEl = document.getElementById('booking-month-title');
            var yEl = document.getElementById('booking-year-title');
            var wEl = document.getElementById('booking-week-range');
            if (!mEl || !yEl) return;
            var loc = getCalendarLocale();
            var tag = loc === 'it' ? 'it-IT' : 'en-GB';
            mEl.textContent = start.toLocaleDateString(tag, { month: 'long' });
            yEl.textContent = String(start.getFullYear());
            if (wEl && end) {
                var lastDay = new Date(end);
                lastDay.setDate(lastDay.getDate() - 1);
                var monthName = start.toLocaleDateString(tag, { month: 'long' });
                var startNum = start.getDate();
                var endNum = lastDay.getDate();
                wEl.textContent = monthName + ' ' + startNum + ' - ' + endNum;
            }
        };
        /* Use the view's actual visible week range so the toolbar label matches the grid column dates */
        var viewStart, viewEnd;
        if (calendar.view && calendar.view.activeStart && calendar.view.activeEnd) {
            viewStart = new Date(calendar.view.activeStart);
            viewEnd = new Date(calendar.view.activeEnd);
        } else {
            viewStart = calendar.getDate();
            viewEnd = new Date(viewStart);
            viewEnd.setDate(viewEnd.getDate() + 7);
        }
        window._bookingHeaderUpdate(viewStart, viewEnd);

        document.getElementById('booking-prev-week').addEventListener('click', function() { calendar.incrementDate({ weeks: -1 }); });
        document.getElementById('booking-next-week').addEventListener('click', function() { calendar.incrementDate({ weeks: 1 }); });
        document.getElementById('booking-prev-month').addEventListener('click', function() { calendar.incrementDate({ months: -1 }); });
        document.getElementById('booking-next-month').addEventListener('click', function() { calendar.incrementDate({ months: 1 }); });
        document.getElementById('booking-prev-year').addEventListener('click', function() { calendar.incrementDate({ years: -1 }); });
        document.getElementById('booking-next-year').addEventListener('click', function() { calendar.incrementDate({ years: 1 }); });

        if (calendarHeaderPlaceholder) calendarHeaderPlaceholder.style.display = 'block';
    }

    /* Single "+" for owner: choose duration/half + optional external appointment in modal */
    calendarContainer.addEventListener('click', function(e) {
        var plus = e.target.closest('.booking-slot-plus');
        if (!plus || !isServiceOwner) return;
        e.preventDefault();
        e.stopPropagation();

        var slotTime = plus.getAttribute('data-slot-time');
        var slotTimeSecond = plus.getAttribute('data-slot-time-second');
        var slotEnd1h = plus.getAttribute('data-slot-end-1h');
        var col = parseInt(plus.getAttribute('data-column'), 10);
        var allowFirst = plus.getAttribute('data-allow-first') === '1';
        var allowSecond = plus.getAttribute('data-allow-second') === '1';
        if (!slotTime || isNaN(col)) return;
        if (!calendar) return;
        if (!selectedServiceId) {
            bookingSwal.fire({ icon: 'info', title: webTranslations.selectServiceSwalTitle, text: webTranslations.selectServiceSwalText, confirmButtonText: webTranslations.ok, confirmButtonColor: '#00b3f1' });
            return;
        }

        var viewStart = calendar.view.activeStart;
        var d = new Date(viewStart.getFullYear(), viewStart.getMonth(), viewStart.getDate());
        d.setDate(d.getDate() + col);
        var parts = slotTime.split(':');
        var hour = parseInt(parts[0], 10);
        var min = parseInt(parts[1], 10) || 0;
        d.setHours(hour, min, 0, 0);

        var dateStr = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        var displayDate = d.toLocaleDateString(getCalendarLocale() === 'it' ? 'it-IT' : 'en-GB', { weekday: 'short', day: 'numeric', month: 'short' });

        var maxEnd = new Date(d.getFullYear(), d.getMonth(), d.getDate());
        maxEnd.setMonth(maxEnd.getMonth() + 6);
        var maxEndStr = maxEnd.getFullYear() + '-' + String(maxEnd.getMonth() + 1).padStart(2, '0') + '-' + String(maxEnd.getDate()).padStart(2, '0');

        function buildEndTimeOptions(startHHmm) {
            var parts = startHHmm.split(':');
            var startM = parseInt(parts[0], 10) * 60 + parseInt(parts[1] || '0', 10);
            var opts = '';
            for (var m = startM + 60; m <= 24 * 60; m += 60) {
                var label = (m >= 24 * 60) ? '23:59' : (String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0'));
                var val = (m >= 24 * 60) ? '23:59' : label;
                var selected = (m === startM + 60) ? ' selected' : '';
                opts += '<option value="' + val + '"' + selected + '>' + label + '</option>';
            }
            return opts;
        }

        var modalHtml = '<div class="text-left mt-2" style="padding:0.5rem 0;text-align:left;">' +
            '<label class="d-flex align-items-center gap-2 mb-2" style="font-weight:600;color:#111827;text-align:left;justify-content:flex-start;">' +
            '<input type="checkbox" id="swal-external-appointment" style="width:16px;height:16px;"> ' + webTranslations.externalAppointment + '</label>' +
            '<label class="block text-sm font-medium mb-1" style="display:block;text-align:left;">' + webTranslations.duration + '</label>' +
            '<select id="swal-slot-duration" class="swal2-input" style="width:100%;margin:0 0 8px 0;box-sizing:border-box;">' +
            '<option value="60" selected>' + webTranslations.oneHour + '</option><option value="30">' + webTranslations.thirtyMinutes + '</option><option value="multi">Multi-hour</option></select>' +
            '<div id="swal-end-wrap" style="display:none;">' +
            '<label class="block text-sm font-medium mb-1" style="display:block;text-align:left;">' + webTranslations.endTime + '</label>' +
            '<select id="swal-end-time" class="swal2-input" style="width:100%;margin:0 0 8px 0;box-sizing:border-box;">' + buildEndTimeOptions(slotTime) + '</select>' +
            '<p style="font-size:0.8rem;color:#6b7280;margin:0 0 8px;">' + webTranslations.multiHourHint + '</p></div>' +
            '<div id="swal-half-wrap" style="display:none;">' +
            '<label class="block text-sm font-medium mb-1" style="display:block;text-align:left;">' + webTranslations.halfHourOption + '</label>' +
            '<select id="swal-half-choice" class="swal2-input" style="width:100%;margin:0 0 8px 0;box-sizing:border-box;">' +
            (allowFirst ? '<option value="first">' + webTranslations.firstHalf + '</option>' : '') +
            (allowSecond ? '<option value="second">' + webTranslations.secondHalf + '</option>' : '') +
            ((allowFirst && allowSecond) ? '<option value="both">' + webTranslations.both + '</option>' : '') +
            '</select></div>' +
            '<div id="swal-repeat-wrap">' +
            '<label class="block text-sm font-medium mb-1" style="display:block;text-align:left;">' + webTranslations.repeat + '</label>' +
            '<select id="swal-repeat-type" class="swal2-input" style="width:100%;margin:0;box-sizing:border-box;">' +
            '<option value="none">' + webTranslations.noRepeat + '</option><option value="daily">' + webTranslations.daily + '</option><option value="weekly">' + webTranslations.weekly + '</option>' +
            '</select>' +
            '<div id="swal-repeat-end-wrap" style="display:none;margin-top:0.5rem;">' +
            '<label class="block text-sm font-medium mb-1" style="display:block;text-align:left;">' + webTranslations.untilDateMax + '</label>' +
            '<input type="date" id="swal-repeat-end" class="swal2-input" style="width:100%;margin:0;box-sizing:border-box;" min="' + dateStr + '" max="' + maxEndStr + '">' +
            '</div></div></div>';

        bookingSwal.fire({
            title: webTranslations.addSlot,
            html: webTranslations.configureSlot
                .replace(':date', displayDate)
                .replace(':time', slotTime) + modalHtml,
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#00b3f1',
            cancelButtonColor: '#6b7280',
            confirmButtonText: webTranslations.save,
            cancelButtonText: webTranslations.cancelButton,
            // Capture values BEFORE SweetAlert destroys the DOM (root cause of save-without-render / ghost slots).
            preConfirm: function() {
                var externalCb = document.getElementById('swal-external-appointment');
                var durationSel = document.getElementById('swal-slot-duration');
                var halfSel = document.getElementById('swal-half-choice');
                var repeatSel = document.getElementById('swal-repeat-type');
                var repeatEnd = document.getElementById('swal-repeat-end');
                var endSel = document.getElementById('swal-end-time');
                return {
                    isExternal: !!(externalCb && externalCb.checked),
                    duration: (durationSel && durationSel.value) || '60',
                    halfChoice: (halfSel && halfSel.value) || 'first',
                    repeatType: (repeatSel && repeatSel.value) || 'none',
                    repeatEndDate: (repeatEnd && repeatEnd.value) || '',
                    endTime: (endSel && endSel.value) || slotEnd1h
                };
            },
            didOpen: function() {
                var durationSel = document.getElementById('swal-slot-duration');
                var halfWrap = document.getElementById('swal-half-wrap');
                var endWrap = document.getElementById('swal-end-wrap');
                var repeatSel = document.getElementById('swal-repeat-type');
                var repeatWrap = document.getElementById('swal-repeat-wrap');
                var repeatEndWrap = document.getElementById('swal-repeat-end-wrap');
                var externalCb = document.getElementById('swal-external-appointment');
                if (!durationSel || !halfWrap || !repeatSel || !repeatWrap || !repeatEndWrap || !externalCb) return;

                function toggleFields() {
                    var isExternal = !!externalCb.checked;
                    var mode = durationSel.value;
                    halfWrap.style.display = mode === '30' ? 'block' : 'none';
                    if (endWrap) endWrap.style.display = mode === 'multi' ? 'block' : 'none';
                    repeatWrap.style.display = isExternal ? 'none' : 'block';
                    if (isExternal) {
                        repeatSel.value = 'none';
                        repeatEndWrap.style.display = 'none';
                    } else {
                        repeatEndWrap.style.display = (repeatSel.value === 'daily' || repeatSel.value === 'weekly') ? 'block' : 'none';
                    }
                }

                durationSel.addEventListener('change', toggleFields);
                repeatSel.addEventListener('change', toggleFields);
                externalCb.addEventListener('change', toggleFields);
                toggleFields();
            }
        }).then(function(result) {
            if (!result.isConfirmed || !result.value) return;

            var form = result.value;
            var isExternal = !!form.isExternal;
            var duration = form.duration || '60';
            var halfChoice = form.halfChoice || 'first';
            var repeatType = form.repeatType || 'none';
            var repeatEndDate = form.repeatEndDate || '';
            var useRepeat = !isExternal && (repeatType === 'daily' || repeatType === 'weekly') && repeatEndDate;

            var intervals = [];
            if (duration === 'multi') {
                var endTime = form.endTime || slotEnd1h;
                var startParts = slotTime.split(':');
                var endParts = endTime.split(':');
                var startM = parseInt(startParts[0], 10) * 60 + parseInt(startParts[1] || '0', 10);
                var endM = parseInt(endParts[0], 10) * 60 + parseInt(endParts[1] || '0', 10);
                if (endTime === '23:59') endM = startM + Math.max(60, (24 * 60) - startM);
                for (var m = startM; m + 59 <= endM; m += 60) {
                    var sH = String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0');
                    var eM = m + 60;
                    var eH = (eM >= 24 * 60) ? '23:59' : (String(Math.floor(eM / 60)).padStart(2, '0') + ':' + String(eM % 60).padStart(2, '0'));
                    intervals.push({ start: sH, end: eH, duration: 60 });
                }
            } else if (duration === '60') {
                intervals.push({ start: slotTime, end: slotEnd1h, duration: 60 });
            } else if (halfChoice === 'both') {
                if (allowFirst) intervals.push({ start: slotTime, end: slotTimeSecond, duration: 30 });
                if (allowSecond) intervals.push({ start: slotTimeSecond, end: slotEnd1h, duration: 30 });
            } else if (halfChoice === 'second') {
                intervals.push({ start: slotTimeSecond, end: slotEnd1h, duration: 30 });
            } else {
                intervals.push({ start: slotTime, end: slotTimeSecond, duration: 30 });
            }

            if (!intervals.length) {
                bookingSwal.fire({ icon: 'error', title: webTranslations.noAvailableOption, text: webTranslations.selectedSlotNotAvailable, confirmButtonText: webTranslations.ok, confirmButtonColor: '#00b3f1' });
                return;
            }

            function postAvailability(startTime, endTime, intendedDuration) {
                var fd = new FormData();
                fd.append('service_id', selectedServiceId);
                fd.append('availability_date', dateStr);
                fd.append('start_time', startTime);
                fd.append('end_time', endTime);
                fd.append('is_active', '1');
                fd.append('intended_duration_minutes', String(intendedDuration || 60));
                if (useRepeat) {
                    fd.append('repeat_type', repeatType);
                    fd.append('repeat_end_date', repeatEndDate);
                }
                return fetch(useRepeat ? availabilityStoreWithRepeatUrl : availabilityStoreUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: fd
                }).then(function(r) { return r.json().then(function(data) { if (!r.ok) throw { status: r.status, data: data }; return data; }); });
            }

            function postExternal(startTime, durationMinutes) {
                var fd = new FormData();
                fd.append('service_id', selectedServiceId);
                fd.append('appointment_date', dateStr);
                fd.append('appointment_time', startTime);
                fd.append('duration_minutes', String(durationMinutes));
                return fetch(externalStoreUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: fd
                }).then(function(r) { return r.json().then(function(data) { if (!r.ok) throw { status: r.status, data: data }; return data; }); });
            }

            var jobs = intervals.map(function(iv) {
                return isExternal ? postExternal(iv.start, iv.duration) : postAvailability(iv.start, iv.end, iv.duration);
            });

            Promise.all(jobs)
                .then(function() {
                    return reloadCalendarAfterSlotChange();
                })
                .then(function() {
                    bookingSwal.fire({
                        icon: 'success',
                        title: isExternal ? webTranslations.externalAppointmentCreated : (useRepeat || intervals.length > 1 ? webTranslations.slotsAdded : webTranslations.slotAdded),
                        text: isExternal ? webTranslations.externalSlotBooked : webTranslations.calendarUpdatedSuccess,
                        confirmButtonText: webTranslations.ok,
                        confirmButtonColor: '#00b3f1',
                        timer: 2200,
                        timerProgressBar: true
                    });
                })
                .catch(function(err) {
                    var msg = err && err.data && err.data.error ? err.data.error : (err && err.error) || webTranslations.couldNotSaveSlot;
                    bookingSwal.fire({ icon: 'error', title: webTranslations.error, text: msg, confirmButtonText: webTranslations.ok, confirmButtonColor: '#00b3f1' });
                    reloadCalendarAfterSlotChange();
                });
        });
    });

    // Keep calendar language in sync with header language toggle
    // Avoid changeView to prevent datesSet->render() duplication bug (Point 9)
    const languageToggle = document.getElementById('language-toggle');
    if (languageToggle) {
        languageToggle.addEventListener('change', function () {
            if (!calendar) return;
            const newLocale = this.checked ? 'it' : 'en';
            setBookingCalendarLocale(newLocale);
            calendar.setOption('locale', newLocale);
        });
    }

    const bookingConfirmModalEl = document.getElementById('bookingConfirmModal');
    const bookingConfirmModal = bookingConfirmModalEl ? new bootstrap.Modal(bookingConfirmModalEl) : null;

    function getAvailabilityDestroyUrl(availabilityId) {
        return availabilityDestroyUrlTemplate.replace('__ID__', encodeURIComponent(availabilityId));
    }

    function showAvailabilitySlotActions(props) {
        var availabilityId = props.availability_id;
        if (!availabilityId) {
            bookingSwal.fire({
                icon: 'error',
                title: webTranslations.slotActionUnavailable,
                text: webTranslations.slotActionUnavailableText,
                confirmButtonText: webTranslations.ok,
                confirmButtonColor: '#00b3f1'
            });
            return;
        }

        var dateLabel = selectedDate
            ? new Date(selectedDate + 'T12:00:00').toLocaleDateString(bookingDateLocaleTag(), {
                weekday: 'short',
                day: '2-digit',
                month: 'short',
                year: 'numeric'
            })
            : '';
        var timeLabel = selectedTimeDisplay || selectedTime || '';

        bookingSwal.fire({
            icon: 'question',
            title: webTranslations.availableSlot,
            html: '<p><strong>' + webTranslations.date + '</strong> ' + dateLabel + '</p><p><strong>' + webTranslations.time + '</strong> ' + timeLabel + '</p>',
            showCancelButton: true,
            confirmButtonText: webTranslations.deleteSlot,
            cancelButtonText: webTranslations.close,
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6b7280'
        }).then(function(result) {
            if (!result.isConfirmed) return;

            fetch(getAvailabilityDestroyUrl(availabilityId), {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
                .then(function(response) {
                    return response.json().then(function(data) {
                        if (!response.ok) throw data;
                        return data;
                    });
                })
                .then(function(data) {
                    bookingSwal.fire({
                        icon: 'success',
                        title: webTranslations.slotDeleted,
                        text: data.message || webTranslations.availabilityDeleted,
                        confirmButtonText: webTranslations.ok,
                        confirmButtonColor: '#00b3f1'
                    });
                    reloadCalendarAfterSlotChange();
                })
                .catch(function(error) {
                    bookingSwal.fire({
                        icon: 'error',
                        title: webTranslations.error,
                        text: (error && (error.error || error.message)) || webTranslations.couldNotDeleteSlot,
                        confirmButtonText: webTranslations.ok,
                        confirmButtonColor: '#00b3f1'
                    });
                });
        });
    }

    function showBookingConfirmModal() {
        if (!selectedDate || !selectedTime) return;
        const serviceOption = serviceSelect.options[serviceSelect.selectedIndex];
        document.getElementById('modal-service').textContent = serviceOption ? serviceOption.text : '';
        document.getElementById('modal-date').textContent = new Date(selectedDate + 'T12:00:00').toLocaleDateString(bookingDateLocaleTag(), {
            weekday: 'short',
            day: '2-digit',
            month: 'short',
            year: 'numeric'
        });
        document.getElementById('modal-time').textContent = selectedTimeDisplay || new Date(selectedDate + 'T' + selectedTime + ':00').toLocaleTimeString(bookingDateLocaleTag(), {
            hour: '2-digit',
            minute: '2-digit',
            hour12: false,
            hourCycle: 'h23'
        });
        var bookingErrorEl = document.getElementById('booking-confirm-error');
        if (bookingErrorEl) {
            bookingErrorEl.style.display = 'none';
            bookingErrorEl.innerHTML = '';
        }
        if (bookingConfirmModal) bookingConfirmModal.show();
    }

    function resetBookingSubmitButton() {
        var submitBtn = document.getElementById('btn-confirm-booking');
        if (!submitBtn) return;
        submitBtn.disabled = false;
        submitBtn.innerHTML = '<i class="far fa-calendar-check"></i> ' + webTranslations.confirmLabel;
    }

    function extractBookingErrorMessage(data, fallback) {
        if (!data) return fallback;
        if (data.error) return data.error;
        if (data.message && typeof data.message === 'string') return data.message;
        if (data.errors && typeof data.errors === 'object') {
            var firstKey = Object.keys(data.errors)[0];
            if (firstKey && data.errors[firstKey] && data.errors[firstKey][0]) {
                return data.errors[firstKey][0];
            }
        }
        return fallback;
    }

    function showBookingError(payload) {
        var data = payload || {};
        var msg = extractBookingErrorMessage(data, webTranslations.errorTryAgain);
        var profileUrl = data.profile_url || customerProfileUrl;
        var isProfileIncomplete = data.code === 'profile_incomplete'
            || /date of birth|data di nascita|complete your profile|completa il profilo/i.test(String(msg));

        resetBookingSubmitButton();
        if (bookingConfirmModal) {
            try { bookingConfirmModal.hide(); } catch (e) {}
        }

        var html = '<p>' + escapeBookingHtml(msg) + '</p>';
        if (isProfileIncomplete) {
            html += '<p style="margin-top:0.75rem;">' + escapeBookingHtml(webTranslations.profileIncompleteHint) + '</p>';
        }

        var swalOpts = {
            icon: 'error',
            title: webTranslations.error,
            html: html,
            confirmButtonColor: '#00b3f1',
            confirmButtonText: isProfileIncomplete ? webTranslations.completeProfileCta : webTranslations.ok,
        };
        if (isProfileIncomplete) {
            swalOpts.showCancelButton = true;
            swalOpts.cancelButtonText = webTranslations.close;
            swalOpts.cancelButtonColor = '#6b7280';
        }

        bookingSwal.fire(swalOpts).then(function(res) {
            if (isProfileIncomplete && res.isConfirmed) {
                window.location.href = profileUrl;
            }
        });
    }

    var btnConfirmBooking = document.getElementById('btn-confirm-booking');
    if (btnConfirmBooking) btnConfirmBooking.addEventListener('click', function() {
        if (!bookingUser) {
            bookingSwal.fire({
                icon: 'warning',
                title: webTranslations.loginRequired,
                text: webTranslations.loginRequiredText,
                confirmButtonText: webTranslations.ok,
                confirmButtonColor: '#00b3f1'
            }).then(function() {
                window.location.href = loginUrl + '?intended=' + encodeURIComponent(returnUrl);
            });
            return;
        }
        var submitBtn = document.getElementById('btn-confirm-booking');
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> ' + webTranslations.submitting;

        var formData = new FormData();
        formData.append('service_id', selectedServiceId);
        formData.append('appointment_date', selectedDate);
        formData.append('appointment_time', selectedTime);
        formData.append('duration_minutes', selectedDurationMinutes || 30);
        formData.append('client_name', bookingUser.name);
        formData.append('client_surname', bookingUser.surname);
        formData.append('client_email', bookingUser.email);
        formData.append('client_phone', bookingUser.phone || '');
        formData.append('client_date_of_birth', bookingUser.date_of_birth);

        fetch(storeUrl, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: formData
        })
        .then(function(response) {
            return response.json().then(function(data) {
                return { ok: response.ok, status: response.status, data: data || {} };
            }).catch(function() {
                return { ok: response.ok, status: response.status, data: {} };
            });
        })
        .then(function(result) {
            if (result.ok && result.data && result.data.success) {
                resetBookingSubmitButton();
                if (bookingConfirmModal) bookingConfirmModal.hide();
                bookingSwal.fire({
                    icon: 'success',
                    title: webTranslations.bookingSubmittedTitle,
                    html: '<p>' + escapeBookingHtml(result.data.message || webTranslations.bookingSuccessDefault) + '</p><p>' + webTranslations.bookingSuccessFollowup + '</p>',
                    confirmButtonText: webTranslations.ok,
                    confirmButtonColor: '#00b3f1'
                }).then(function() {
                    window.location.href = appointmentsIndexUrl;
                });
                return;
            }

            if (result.status === 403 && result.data && result.data.code === 'email_unverified') {
                resetBookingSubmitButton();
                if (bookingConfirmModal) {
                    try { bookingConfirmModal.hide(); } catch (e) {}
                }
                bookingSwal.fire({
                    icon: 'info',
                    title: webTranslations.emailUnverified,
                    text: extractBookingErrorMessage(result.data, webTranslations.emailUnverifiedText),
                    confirmButtonText: webTranslations.verifyEmailCta,
                    confirmButtonColor: '#00b3f1'
                }).then(function() {
                    window.location.href = (result.data.verify_url || verifyEmailUrl);
                });
                return;
            }

            if (result.status === 401 || (result.status === 403 && !bookingUser)) {
                resetBookingSubmitButton();
                if (bookingConfirmModal) {
                    try { bookingConfirmModal.hide(); } catch (e) {}
                }
                bookingSwal.fire({
                    icon: 'warning',
                    title: webTranslations.loginRequired,
                    text: extractBookingErrorMessage(result.data, webTranslations.loginRequiredText),
                    confirmButtonText: webTranslations.ok,
                    confirmButtonColor: '#00b3f1'
                }).then(function() {
                    window.location.href = loginUrl + '?intended=' + encodeURIComponent(returnUrl);
                });
                return;
            }

            showBookingError(result.data);
        })
        .catch(function() {
            showBookingError({ error: webTranslations.errorTryAgain });
        });
    });

    var initialService = resolveInitialServiceId();
    if (initialService) {
        applyServiceSelection(initialService, { skipPersist: false });
    } else {
        calendarNoService.style.display = 'block';
        calendarContainer.style.display = 'none';
    }
});
</script>
@endpush
@endsection
