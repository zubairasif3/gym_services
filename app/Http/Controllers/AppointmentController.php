<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\ClientCancellationTracking;
use App\Models\ExternalCalendarEvent;
use App\Models\Service;
use App\Models\ServiceAvailability;
use App\Models\User;
use App\Notifications\AppointmentCancelledByClient;
use App\Notifications\AppointmentCancelledByProfessional;
use App\Notifications\AppointmentConfirmed;
use App\Notifications\AppointmentRequestReceived;
use App\Notifications\NewBookingRequest;
use App\Services\CancellationTrackingService;
use App\Services\ChatService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AppointmentController extends Controller
{
    protected $cancellationService;

    protected $chatService;

    public function __construct()
    {
        $this->cancellationService = app(CancellationTrackingService::class);
        $this->chatService = app(ChatService::class);
    }

    /**
     * Show booking interface for a professional
     */
    public function book($username)
    {
        try {
            $professional = User::where('username', $username)
                ->where('user_type', 3)
                ->with(['services' => function ($query) {
                    $query->where('is_active', true);
                }])
                ->firstOrFail();

            $authUser = Auth::user();
            $authType = $authUser ? (int) $authUser->user_type : null;
            $isOwner = $authUser && (int) $authUser->id === (int) $professional->id;

            // Allow clients to book, or the professional owner to manage their calendar.
            // Use a named route instead of back() so missing referers cannot 500/loop.
            if ($authUser && $authType !== 2 && ! $isOwner) {
                return redirect()->route('web.index')->with('error', __('web.booking.only_clients_book'));
            }

            $isServiceOwner = $authUser && (
                $isOwner
                || ($authUser->username && $professional->username && $authUser->username === $professional->username)
            );

            Log::info('[Booking] book()', [
                'url_username' => $username,
                'professional_id' => $professional->id,
                'professional_username' => $professional->username,
                'auth_id' => $authUser?->id,
                'auth_username' => $authUser->username ?? null,
                'auth_email' => $authUser->email ?? null,
                'isServiceOwner' => $isServiceOwner,
            ]);

            return view('web.appointments.book', compact('professional', 'isServiceOwner'));
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('[Booking] book() failed', [
                'url_username' => $username,
                'auth_id' => Auth::id(),
                'exception' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            throw $e;
        }
    }

    /**
     * List client's appointments (clients only) — Point 8
     */
    public function index()
    {
        if (! Auth::check() || Auth::user()->user_type !== 2) {
            return redirect()->route('web.index')->with('error', __('web.booking.only_clients_view_appointments'));
        }

        $appointments = Appointment::where('client_id', Auth::id())
            ->with(['service', 'professional'])
            ->orderByDesc('appointment_date')
            ->orderByDesc('appointment_time')
            ->get();

        $tracking = ClientCancellationTracking::getOrCreateForCurrentMonth(Auth::id());
        $canBook = ClientCancellationTracking::canClientBook(Auth::id());

        return view('web.appointments.index', compact('appointments', 'tracking', 'canBook'));
    }

    /**
     * Store a new appointment booking request
     */
    public function store(Request $request)
    {
        // Check if user is authenticated and is a client
        if (! Auth::check() || Auth::user()->user_type !== 2) {
            return response()->json(['error' => __('web.booking.only_clients_book')], 403);
        }

        $request->validate([
            'service_id' => 'required|exists:services,id',
            // Same-day future slots allowed; past times rejected below via datetime check (Europe/Rome).
            'appointment_date' => 'required|date|after_or_equal:today',
            'appointment_time' => 'required|date_format:H:i',
            'duration_minutes' => 'nullable|in:30,60',
        ]);

        $service = Service::findOrFail($request->service_id);
        $professional = $service->user;

        if (! $professional || $professional->trashed() || (int) $professional->user_type !== 3) {
            return response()->json(['error' => __('web.booking.professional_not_found')], 404);
        }

        // Use logged-in user credentials
        $user = Auth::user();
        $clientName = $user->name;
        $clientSurname = $user->surname;
        $clientEmail = $user->email;
        $clientPhone = $user->profile?->phone ?? null;
        $clientDateOfBirth = $user->profile?->date_of_birth?->format('Y-m-d');

        if (! $clientDateOfBirth) {
            return response()->json([
                'error' => __('web.booking.dob_required_booking'),
                'code' => 'profile_incomplete',
                'profile_url' => route('customer.profile'),
            ], 422);
        }

        // Reject past appointments (timezone = Europe/Rome via config/app.php)
        $appointmentDateTime = Carbon::parse($request->appointment_date.' '.$request->appointment_time);
        if ($appointmentDateTime->lte(now())) {
            return response()->json(['error' => __('web.booking.invalid_selection_text')], 422);
        }

        // Check if client is blocked from booking
        if (! ClientCancellationTracking::canClientBook(Auth::id())) {
            $tracking = ClientCancellationTracking::getOrCreateForCurrentMonth(Auth::id());
            $blockedLabel = $tracking->blocked_until->locale(app()->getLocale())->isoFormat('LL');

            return response()->json([
                'error' => __('web.booking.cancellation_blocked_until', ['date' => $blockedLabel]),
            ], 403);
        }

        $durationMinutes = (int) ($request->duration_minutes ?? 30);
        $dateStr = $request->appointment_date;
        $slotStart = $request->appointment_time;
        $slotStartCarbon = Carbon::createFromFormat('H:i', $slotStart);
        $ourStartM = (int) $slotStartCarbon->format('H') * 60 + (int) $slotStartCarbon->format('i');
        $ourEndM = $ourStartM + $durationMinutes;
        $slotEndForCoverage = sprintf('%02d:%02d:00', intdiv($ourEndM, 60) % 24, $ourEndM % 60);
        if ($ourEndM >= 24 * 60) {
            $slotEndForCoverage = '23:59:59';
        }

        try {
            $appointment = DB::transaction(function () use (
                $service,
                $professional,
                $clientName,
                $clientSurname,
                $clientEmail,
                $clientPhone,
                $clientDateOfBirth,
                $dateStr,
                $slotStart,
                $slotEndForCoverage,
                $ourStartM,
                $ourEndM,
                $durationMinutes,
                $request
            ) {
                // Lock availability rows covering this service/date to serialize concurrent bookings.
                $availabilityRows = ServiceAvailability::where('service_id', $service->id)
                    ->whereDate('availability_date', $dateStr)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->get();

                $isAvailable = $availabilityRows->contains(function ($availability) use ($ourStartM, $ourEndM) {
                    $avStartM = (int) $availability->start_time->format('H') * 60 + (int) $availability->start_time->format('i');
                    $avEndM = (int) $availability->end_time->format('H') * 60 + (int) $availability->end_time->format('i');
                    // Treat near-hour end (e.g. 23:59 with 60-min preferred duration) as covering full slot.
                    $pref = (int) ($availability->slot_duration_minutes ?? 0);
                    if ($pref >= ($ourEndM - $ourStartM) && $avStartM <= $ourStartM && ($avEndM + 1) >= $ourEndM) {
                        return true;
                    }

                    return $avStartM <= $ourStartM && $avEndM >= $ourEndM;
                });

                if (! $isAvailable) {
                    // Fallback string compare for standard cases
                    $isAvailable = $availabilityRows->contains(function ($availability) use ($slotStart, $slotEndForCoverage) {
                        return $availability->start_time->format('H:i:s') <= (strlen($slotStart) === 5 ? $slotStart.':00' : $slotStart)
                            && $availability->end_time->format('H:i:s') >= $slotEndForCoverage;
                    });
                }

                if (! $isAvailable) {
                    throw new \RuntimeException('slot_not_available');
                }

                // Lock active appointments for this professional on this date (cross-service).
                $existing = Appointment::where('professional_id', $professional->id)
                    ->whereDate('appointment_date', $dateStr)
                    ->whereIn('status', ['pending', 'confirmed'])
                    ->lockForUpdate()
                    ->get();

                if (Appointment::professionalHasOverlap($professional->id, $dateStr, $ourStartM, $ourEndM, null, $existing)) {
                    throw new \RuntimeException('slot_already_booked');
                }

                return Appointment::create([
                    'service_id' => $service->id,
                    'client_id' => Auth::id(),
                    'professional_id' => $professional->id,
                    'appointment_date' => $request->appointment_date,
                    'appointment_time' => $request->appointment_time,
                    'duration_minutes' => $durationMinutes,
                    'status' => 'pending',
                    'client_name' => $clientName,
                    'client_surname' => $clientSurname,
                    'client_email' => $clientEmail,
                    'client_phone' => $clientPhone,
                    'client_date_of_birth' => $clientDateOfBirth,
                ]);
            });
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'slot_not_available') {
                return response()->json(['error' => __('web.booking.slot_not_available')], 422);
            }
            if ($e->getMessage() === 'slot_already_booked') {
                return response()->json(['error' => __('web.booking.slot_already_booked')], 422);
            }
            Log::error('Appointment store: create failed', ['exception' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            return response()->json(['error' => __('web.booking.store_appointment_failed')], 500);
        } catch (\Exception $e) {
            Log::error('Appointment store: create failed', ['exception' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            return response()->json(['error' => __('web.booking.store_appointment_failed')], 500);
        }

        // Send notifications and chat message after commit.
        // Professional email is queued with 10s delay to avoid Mailtrap "too many emails per second" (client email sends now).
        try {
            $user->notify(new AppointmentRequestReceived($appointment));
            $professional->notify(new NewBookingRequest($appointment));
            $this->chatService->sendNewBookingRequestMessage($appointment);
        } catch (\Exception $e) {
            Log::error('Appointment store: notifications/chat failed after create', ['appointment_id' => $appointment->id, 'exception' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            // Appointment is already saved; still return success
        }

        return response()->json([
            'success' => true,
            'message' => __('web.booking.booking_success_default'),
            'appointment_id' => $appointment->id,
        ]);
    }

    /**
     * Confirm an appointment (Professional only)
     */
    public function confirm(Request $request, Appointment $appointment)
    {
        // Check if user is the professional
        if (Auth::id() !== $appointment->professional_id || Auth::user()->user_type !== 3) {
            return response()->json(['error' => __('web.booking.unauthorized')], 403);
        }

        if ($appointment->status !== 'pending') {
            return response()->json(['error' => __('web.booking.only_pending_can_confirm')], 422);
        }

        DB::beginTransaction();
        try {
            $appointment->update(['status' => 'confirmed']);

            // Send notifications
            $client = $appointment->client;
            $client->notify(new AppointmentConfirmed($appointment));

            // Send chat message with buttons
            $this->chatService->sendAppointmentConfirmationMessage($appointment);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => __('web.booking.confirm_appointment_success'),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json(['error' => __('web.booking.confirm_appointment_failed')], 500);
        }
    }

    /**
     * Cancel appointment by client
     */
    public function cancelByClient(Request $request, Appointment $appointment)
    {
        // Check if user is the client
        if (Auth::id() !== $appointment->client_id) {
            return response()->json(['error' => __('web.booking.unauthorized')], 403);
        }

        if ($appointment->status === 'cancelled') {
            return response()->json(['error' => __('web.booking.appointment_already_cancelled')], 422);
        }

        $isPendingRequest = $appointment->status === 'pending';

        // Confirmed appointments keep the 24-hour window; pending requests can be withdrawn anytime.
        if (! $isPendingRequest && ! $appointment->canBeCancelled()) {
            return response()->json([
                'error' => __('web.booking.cancel_must_be_24h'),
            ], 422);
        }

        $request->validate([
            'cancellation_reason' => 'nullable|string|max:500',
        ]);

        DB::beginTransaction();
        try {
            $appointment->update([
                'status' => 'cancelled',
                'cancelled_by' => 'client',
                'cancelled_at' => now(),
                'cancellation_reason' => $request->cancellation_reason,
            ]);

            if (! $isPendingRequest) {
                $this->cancellationService->trackCancellation($appointment->client_id);
            }

            // Send notification to professional
            $professional = $appointment->professional;
            $professional->notify(new AppointmentCancelledByClient($appointment));

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => __('web.booking.appointment_cancelled_success'),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json(['error' => __('web.booking.cancel_appointment_failed')], 500);
        }
    }

    /**
     * Cancel appointment by professional
     */
    public function cancelByProfessional(Request $request, Appointment $appointment)
    {
        // Check if user is the professional
        if (Auth::id() !== $appointment->professional_id || Auth::user()->user_type !== 3) {
            return response()->json(['error' => __('web.booking.unauthorized')], 403);
        }

        if ($appointment->status === 'cancelled') {
            return response()->json(['error' => __('web.booking.appointment_already_cancelled')], 422);
        }

        $request->validate([
            'cancellation_reason' => 'nullable|string|max:500',
        ]);

        DB::beginTransaction();
        try {
            $appointment->update([
                'status' => 'cancelled',
                'cancelled_by' => 'professional',
                'cancelled_at' => now(),
                'cancellation_reason' => $request->cancellation_reason,
            ]);

            // Send notifications
            $client = $appointment->client;
            $client->notify(new AppointmentCancelledByProfessional($appointment));

            // Send chat message
            $this->chatService->sendAppointmentCancellationMessage($appointment);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => __('web.booking.appointment_cancelled_success'),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json(['error' => __('web.booking.cancel_appointment_failed')], 500);
        }
    }

    /**
     * Store external appointment (Professional only)
     */
    public function storeExternal(Request $request)
    {
        if (Auth::user()->user_type !== 3) {
            return response()->json(['error' => __('web.booking.only_professionals_external')], 403);
        }

        $request->validate([
            'service_id' => 'required|exists:services,id',
            'appointment_date' => 'required|date',
            'appointment_time' => 'required|date_format:H:i',
            'duration_minutes' => 'nullable|in:30,60',
            'external_color' => 'nullable|string|max:50',
        ]);

        $service = Service::findOrFail($request->service_id);

        // Check if professional owns the service
        if ($service->user_id !== Auth::id()) {
            return response()->json(['error' => __('web.booking.unauthorized')], 403);
        }

        try {
            $appointment = DB::transaction(function () use ($request, $service) {
                $durationMinutes = (int) ($request->duration_minutes ?? 30);
                $dateStr = $request->appointment_date;
                $slotStartCarbon = Carbon::createFromFormat('H:i', $request->appointment_time);
                $ourStartM = (int) $slotStartCarbon->format('H') * 60 + (int) $slotStartCarbon->format('i');
                $ourEndM = $ourStartM + $durationMinutes;

                $existing = Appointment::where('professional_id', Auth::id())
                    ->whereDate('appointment_date', $dateStr)
                    ->whereIn('status', ['pending', 'confirmed'])
                    ->lockForUpdate()
                    ->get();

                if (Appointment::professionalHasOverlap(Auth::id(), $dateStr, $ourStartM, $ourEndM, null, $existing)) {
                    throw new \RuntimeException('slot_already_booked');
                }

                return Appointment::create([
                    'service_id' => $service->id,
                    'client_id' => Auth::id(),
                    'professional_id' => Auth::id(),
                    'appointment_date' => $request->appointment_date,
                    'appointment_time' => $request->appointment_time,
                    'duration_minutes' => $durationMinutes,
                    'status' => 'confirmed',
                    'is_external' => true,
                    'external_color' => $request->external_color ?? '#00b3f1',
                    'client_name' => 'External',
                    'client_surname' => 'Appointment',
                    'client_email' => Auth::user()->email,
                    'client_date_of_birth' => now()->subYears(30),
                ]);
            });
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'slot_already_booked') {
                return response()->json(['error' => __('web.booking.slot_already_booked')], 422);
            }

            Log::error('External appointment create failed', ['exception' => $e->getMessage()]);

            return response()->json(['error' => __('web.booking.external_appointment_failed')], 500);
        } catch (\Exception $e) {
            Log::error('External appointment create failed', ['exception' => $e->getMessage()]);

            return response()->json(['error' => __('web.booking.external_appointment_failed')], 500);
        }

        return response()->json([
            'success' => true,
            'message' => __('web.booking.external_appointment_created_success'),
            'appointment' => $appointment,
        ]);
    }

    /**
     * Get calendar data (AJAX endpoint)
     */
    public function calendarData(Request $request)
    {
        if (Auth::user()->user_type !== 3) {
            return response()->json(['error' => __('web.booking.unauthorized')], 403);
        }

        $request->validate([
            'start' => 'required|date',
            'end' => 'required|date',
            'service_id' => 'nullable|exists:services,id',
        ]);

        $professionalId = Auth::id();
        $start = Carbon::parse($request->start);
        $end = Carbon::parse($request->end);

        // Get appointments
        $appointmentsQuery = Appointment::where('professional_id', $professionalId)
            ->whereDate('appointment_date', '>=', $start->toDateString())
            ->whereDate('appointment_date', '<=', $end->toDateString());

        if ($request->service_id) {
            $appointmentsQuery->where('service_id', $request->service_id);
        }

        $appointments = $appointmentsQuery->with(['service', 'client'])
            ->get()
            ->map(function ($appointment) {
                $color = match ($appointment->status) {
                    'pending' => '#dc3545',   // Red - Waiting/Pending
                    'confirmed' => '#28a745', // Green - Booked
                    'cancelled' => '#6c757d', // Gray
                    default => ($appointment->is_external ? ($appointment->external_color ?? '#0ea5e9') : '#00b3f1'),
                };

                $durationMinutes = (int) ($appointment->duration_minutes ?? 30);
                $startCarbon = Carbon::parse($appointment->appointment_date->format('Y-m-d').' '.$appointment->appointment_time->format('H:i:s'));
                $startStr = $startCarbon->format('Y-m-d\TH:i:s');
                $endStr = $startCarbon->copy()->addMinutes($durationMinutes)->format('Y-m-d\TH:i:s');

                return [
                    'id' => $appointment->id,
                    'title' => $appointment->is_external
                        ? ('External - '.$appointment->service->title)
                        : ($appointment->service->title.' - '.$appointment->client_name),
                    'start' => $startStr,
                    'end' => $endStr,
                    'backgroundColor' => $color,
                    'borderColor' => $color,
                    'color' => $color,
                    'extendedProps' => [
                        'status' => $appointment->status,
                        'is_external' => (bool) $appointment->is_external,
                        'service_id' => $appointment->service_id,
                        'client_name' => $appointment->client_name.' '.$appointment->client_surname,
                        'client_email' => $appointment->client_email ?? '',
                        'client_phone' => $appointment->client_phone ?? '',
                    ],
                ];
            });

        $googleEvents = ExternalCalendarEvent::blockingBetween(
            (int) $professionalId,
            $start->copy()->startOfDay(),
            $end->copy()->endOfDay(),
        )->map(fn (ExternalCalendarEvent $event) => $event->toCalendarEvent());

        $appointments = $appointments->concat($googleEvents)->values();

        // Get availabilities (for display as available slots) - by date in range
        $availabilitiesQuery = ServiceAvailability::whereHas('service', function ($q) use ($professionalId) {
            $q->where('user_id', $professionalId);
        })
            ->where('is_active', true)
            ->whereDate('availability_date', '>=', $start->toDateString())
            ->whereDate('availability_date', '<=', $end->toDateString());

        if ($request->service_id) {
            $availabilitiesQuery->where('service_id', $request->service_id);
        }

        $availabilities = $availabilitiesQuery->get()
            ->map(function ($availability) {
                $dateStr = $availability->availability_date->format('Y-m-d');

                return [
                    'title' => __('web.booking.event_available'),
                    'start' => $dateStr.'T'.$availability->start_time->format('H:i:s'),
                    'end' => $dateStr.'T'.$availability->end_time->format('H:i:s'),
                    'color' => '#00b3f1',
                    'display' => 'background',
                    'rendering' => 'background',
                ];
            });

        return response()->json([
            'appointments' => $appointments,
            'availabilities' => $availabilities,
        ]);
    }

    /**
     * Get available time slots for a service on a specific date
     */
    public function getAvailableSlots(Request $request)
    {
        $request->validate([
            'service_id' => 'required|exists:services,id',
            'date' => 'required|date',
        ]);

        $service = Service::findOrFail($request->service_id);
        $date = Carbon::parse($request->date);
        $dateStr = $date->toDateString();

        $availabilities = ServiceAvailability::where('service_id', $service->id)
            ->whereDate('availability_date', $dateStr)
            ->where('is_active', true)
            ->orderBy('start_time')
            ->get();

        $appointmentsForDate = Appointment::where('professional_id', $service->user_id)
            ->whereDate('appointment_date', $dateStr)
            ->whereIn('status', ['pending', 'confirmed'])
            ->get();

        $slots = [];
        $now = now();
        foreach ($availabilities as $availability) {
            $start = Carbon::parse($dateStr.' '.$availability->start_time->format('H:i:s'));
            $end = Carbon::parse($dateStr.' '.$availability->end_time->format('H:i:s'));
            $step = (int) ($availability->slot_duration_minutes ?? 60);
            if ($step < 30) {
                $step = 30;
            }
            // Prefer stepping by actual slot length; for long windows still offer 30/60 bookable starts.
            $step = in_array($step, [30, 60], true) ? $step : (($step >= 60) ? 60 : 30);
            $current = $start->copy();
            while ($current->lt($end)) {
                $remaining = $current->diffInMinutes($end);
                // Honor preferred duration; if availability claims 60 but clock span is 59 (23:00–23:59), treat as 60.
                $pref = (int) ($availability->slot_duration_minutes ?? $step);
                $slotLen = $pref >= 60 && $remaining >= 59 ? 60 : (($remaining >= 60) ? 60 : 30);
                if ($remaining < 30 && ! ($pref >= 30 && $remaining >= 29)) {
                    break;
                }
                if ($slotLen > $remaining && $pref >= $slotLen && $remaining >= ($slotLen - 1)) {
                    // allow near-full hour at end of day
                } elseif ($slotLen > $remaining) {
                    $slotLen = 30;
                    if ($remaining < 30) {
                        break;
                    }
                }

                $slotTime = $current->format('H:i');
                $startM = (int) $current->format('H') * 60 + (int) $current->format('i');
                $endM = $startM + $slotLen;
                $overlaps = Appointment::professionalHasOverlap(
                    (int) $service->user_id,
                    $dateStr,
                    $startM,
                    $endM,
                    null,
                    $appointmentsForDate
                );
                $slotDateTime = $current->copy();
                if (! $overlaps && $slotDateTime->gt($now)) {
                    $slots[] = [
                        'time' => $slotTime,
                        'display' => $current->format('h:i A').($slotLen === 60 ? ' (1 hour)' : ''),
                        'duration_minutes' => $slotLen,
                    ];
                }
                $current->addMinutes($slotLen >= 60 ? 60 : 30);
            }
        }

        return response()->json(['slots' => $slots]);
    }

    /**
     * Public calendar data for booking UI.
     *
     * Privacy:
     * - Professional (as_owner): all Available / Waiting / Booked for their services
     * - Logged-in customer: Available + their own Waiting/Booked only
     * - Guests / other customers: Available only (no other customers' occupancy)
     */
    public function publicCalendarData(Request $request, string $username)
    {
        $professional = User::where('username', $username)
            ->where('user_type', 3)
            ->first();

        if (! $professional) {
            return response()->json(['error' => __('web.booking.professional_not_found')], 404);
        }

        $request->validate([
            'service_id' => 'required|exists:services,id',
            'start' => 'required|date',
            'end' => 'required|date',
            'as_owner' => 'nullable|boolean',
        ]);

        $service = Service::where('id', $request->service_id)
            ->where('user_id', $professional->id)
            ->where('is_active', true)
            ->first();

        if (! $service) {
            return response()->json(['error' => __('web.booking.service_not_found_unavailable')], 404);
        }

        $start = Carbon::parse($request->start)->startOfDay();
        $end = Carbon::parse($request->end);
        $rangeStart = $start->toDateString();
        $rangeEnd = $end->copy()->subDay()->toDateString();

        $isOwner = $request->boolean('as_owner')
            && Auth::check()
            && (int) Auth::id() === (int) $professional->id;
        $viewerId = Auth::check() ? (int) Auth::id() : null;

        $availabilities = ServiceAvailability::where('service_id', $service->id)
            ->where('is_active', true)
            ->whereDate('availability_date', '>=', $rangeStart)
            ->whereDate('availability_date', '<=', $rangeEnd)
            ->orderBy('availability_date')
            ->orderBy('start_time')
            ->get();

        // Eager-load appointments once for the whole range (fixes N+1 in availability loop).
        // Cross-service occupancy for this professional so Available isn't shown over other-service bookings.
        $appointmentsByDate = Appointment::where('professional_id', $professional->id)
            ->whereDate('appointment_date', '>=', $rangeStart)
            ->whereDate('appointment_date', '<=', $rangeEnd)
            ->whereIn('status', ['pending', 'confirmed'])
            ->with('service')
            ->get()
            ->groupBy(fn ($apt) => $apt->appointment_date->format('Y-m-d'));

        $externalEvents = ExternalCalendarEvent::blockingBetween(
            (int) $professional->id,
            Carbon::parse($rangeStart)->startOfDay(),
            Carbon::parse($rangeEnd)->endOfDay(),
        );

        $now = now();
        $events = [];

        foreach ($availabilities as $availability) {
            $dateStr = $availability->availability_date->format('Y-m-d');
            $slotStart = Carbon::parse($dateStr.' '.$availability->start_time->format('H:i:s'));
            $slotEnd = Carbon::parse($dateStr.' '.$availability->end_time->format('H:i:s'));
            $clockDurationM = $slotStart->diffInMinutes($slotEnd);
            $slotDurationPref = (int) ($availability->slot_duration_minutes ?? 60);
            // Prefer declared duration so 23:00–23:59 with pref=60 still renders as 1h (no ghost 23:30).
            $availabilityDurationM = max($clockDurationM, $slotDurationPref >= 60 ? 60 : $clockDurationM);

            $appointmentsForDate = $appointmentsByDate->get($dateStr, collect());

            $overlapsSegment = function ($segStart, $segEnd) use ($appointmentsForDate) {
                $segStartM = (int) $segStart->format('H') * 60 + (int) $segStart->format('i');
                $segEndM = (int) $segEnd->format('H') * 60 + (int) $segEnd->format('i');
                foreach ($appointmentsForDate as $apt) {
                    $dur = (int) ($apt->duration_minutes ?? 30);
                    $aptStartM = (int) $apt->appointment_time->format('H') * 60 + (int) $apt->appointment_time->format('i');
                    $aptEndM = $aptStartM + $dur;
                    if (Appointment::rangesOverlap($segStartM, $segEndM, $aptStartM, $aptEndM)) {
                        return $apt;
                    }
                }

                return null;
            };

            $externalBlocks = function ($segStart, $segEnd) use ($externalEvents, $dateStr) {
                $segStartM = (int) $segStart->format('H') * 60 + (int) $segStart->format('i');
                $segEndM = (int) $segEnd->format('H') * 60 + (int) $segEnd->format('i');
                foreach ($externalEvents as $event) {
                    $range = $event->minuteRangeOnDate($dateStr);
                    if ($range && Appointment::rangesOverlap($segStartM, $segEndM, $range[0], $range[1])) {
                        return true;
                    }
                }

                return false;
            };

            $current = $slotStart->copy();
            while ($current->lt($slotEnd)) {
                $segmentEnd30 = $current->copy()->addMinutes(30);
                $segmentEnd60 = $current->copy()->addMinutes(60);
                $slotTime = $current->format('H:i');
                $remaining = $current->diffInMinutes($slotEnd);
                $treatAsFullHour = $slotDurationPref >= 60 && ($remaining >= 59 || $segmentEnd60->lte($slotEnd));

                $appointment = $overlapsSegment($current->copy(), $segmentEnd30->copy());
                if (! $appointment && $treatAsFullHour) {
                    $appointment = $overlapsSegment($current->copy(), $segmentEnd60->copy());
                }

                $fullHourFree = $treatAsFullHour
                    && ! $overlapsSegment($current->copy(), $segmentEnd60->copy())
                    && ! $externalBlocks($current->copy(), $segmentEnd60->copy());

                if ($appointment) {
                    // Only expose Waiting/Booked for the owning professional or the booking customer.
                    $isOwnBooking = $viewerId && (int) $appointment->client_id === $viewerId;
                    $sameService = (int) $appointment->service_id === (int) $service->id;

                    $appointmentDuration = (int) ($appointment->duration_minutes ?? 30);
                    $appointmentStart = Carbon::parse($appointment->appointment_date->format('Y-m-d').' '.$appointment->appointment_time->format('H:i:s'));
                    $appointmentEnd = $appointmentStart->copy()->addMinutes($appointmentDuration);

                    if ($sameService && ($isOwner || $isOwnBooking)) {
                        if ($isOwnBooking && ! $isOwner) {
                            $title = $appointment->status === 'pending'
                                ? __('web.booking.your_request')
                                : __('web.booking.your_booking');
                        } else {
                            $title = $appointment->status === 'pending' ? 'Waiting' : 'Booked';
                        }
                        $color = $appointment->status === 'pending' ? '#dc3545' : '#28a745';
                        $extendedProps = [
                            'time' => $appointment->appointment_time->format('H:i'),
                            'date' => $appointment->appointment_date->format('Y-m-d'),
                            'bookable' => false,
                            'duration_minutes' => $appointmentDuration,
                            'status' => $appointment->status,
                            'is_own_booking' => (bool) $isOwnBooking,
                        ];

                        if ($isOwner) {
                            $extendedProps['service_title'] = $appointment->service->title ?? '';
                            $extendedProps['client_name'] = trim(($appointment->client_name ?? '').' '.($appointment->client_surname ?? ''));
                            $extendedProps['client_email'] = $appointment->client_email ?? '';
                            $extendedProps['client_phone'] = $appointment->client_phone ?? '';
                            $extendedProps['appointment_id'] = $appointment->id;
                        }

                        $events[] = [
                            'title' => $title,
                            'start' => $dateStr.'T'.$appointmentStart->format('H:i:s'),
                            'end' => $dateStr.'T'.$appointmentEnd->format('H:i:s'),
                            'color' => $color,
                            'extendedProps' => $extendedProps,
                        ];
                    }

                    // Always advance past occupied time so Available is not shown on top.
                    $current = $appointmentEnd->greaterThan($current) ? $appointmentEnd->copy() : $current->copy()->addMinutes(30);

                    continue;
                }

                if ($externalBlocks($current->copy(), $segmentEnd30->copy())) {
                    $current->addMinutes(30);

                    continue;
                }

                /* Past hours today are not bookable — hide for customers; owners still see structure via +. */
                $slotIsPast = $current->lte($now);
                if ($slotIsPast && ! $isOwner) {
                    $current->addMinutes($fullHourFree ? 60 : 30);

                    continue;
                }

                if ($fullHourFree) {
                    $endDisplay = $segmentEnd60->copy();
                    if ($endDisplay->gt($slotEnd) && $slotDurationPref >= 60) {
                        $endDisplay = $slotEnd->copy()->addMinute(); // display full hour for 23:59 edges
                        if ($endDisplay->format('H:i') === '00:00') {
                            $endDisplay = Carbon::parse($dateStr.' 23:59:59');
                        }
                    }
                    $events[] = [
                        'title' => 'Available (1h)',
                        'start' => $dateStr.'T'.$current->format('H:i:s'),
                        'end' => $dateStr.'T'.($segmentEnd60->lte($slotEnd) ? $segmentEnd60->format('H:i:s') : $slotEnd->format('H:i:s')),
                        'color' => '#00b3f1',
                        'extendedProps' => [
                            'availability_id' => $availability->id,
                            'time' => $slotTime,
                            'date' => $dateStr,
                            'bookable' => ! $slotIsPast,
                            'duration_minutes' => 60,
                        ],
                    ];
                    $current->addMinutes(60);

                    continue;
                }

                if ($remaining < 30 && ! ($slotDurationPref >= 30 && $remaining >= 29)) {
                    break;
                }

                $segmentEnd = $segmentEnd30->lte($slotEnd) ? $segmentEnd30->copy() : $slotEnd->copy();
                $events[] = [
                    'title' => 'Available',
                    'start' => $dateStr.'T'.$current->format('H:i:s'),
                    'end' => $dateStr.'T'.$segmentEnd->format('H:i:s'),
                    'color' => '#00b3f1',
                    'extendedProps' => [
                        'availability_id' => $availability->id,
                        'time' => $slotTime,
                        'date' => $dateStr,
                        'bookable' => ! $slotIsPast,
                        'duration_minutes' => 30,
                    ],
                ];

                $current->addMinutes(30);
            }
        }

        // External appointments: visible to owner; never leak to other customers/guests.
        if ($isOwner) {
            $externalAppointments = Appointment::where('service_id', $service->id)
                ->whereDate('appointment_date', '>=', $rangeStart)
                ->whereDate('appointment_date', '<=', $rangeEnd)
                ->where('is_external', true)
                ->whereIn('status', ['pending', 'confirmed'])
                ->get();

            $existingKeys = [];
            foreach ($events as $ev) {
                $existingKeys[$ev['start'].'|'.$ev['end']] = true;
            }

            foreach ($externalAppointments as $appointment) {
                $durationMinutes = (int) ($appointment->duration_minutes ?? 30);
                $startCarbon = Carbon::parse($appointment->appointment_date->format('Y-m-d').' '.$appointment->appointment_time->format('H:i:s'));
                $startStr = $startCarbon->format('Y-m-d\TH:i:s');
                $endStr = $startCarbon->copy()->addMinutes($durationMinutes)->format('Y-m-d\TH:i:s');
                $key = $startStr.'|'.$endStr;

                if (isset($existingKeys[$key])) {
                    continue;
                }

                $externalColor = match ($appointment->status) {
                    'pending' => '#dc3545',
                    'confirmed' => '#28a745',
                    'cancelled' => '#6c757d',
                    default => ($appointment->external_color ?? '#0ea5e9'),
                };

                $events[] = [
                    'title' => 'Booked',
                    'start' => $startStr,
                    'end' => $endStr,
                    'color' => $externalColor,
                    'extendedProps' => [
                        'time' => $appointment->appointment_time->format('H:i'),
                        'date' => $appointment->appointment_date->format('Y-m-d'),
                        'bookable' => false,
                        'duration_minutes' => $durationMinutes,
                        'status' => $appointment->status,
                        'is_external' => true,
                        'service_title' => $appointment->service->title ?? '',
                        'client_name' => trim(($appointment->client_name ?? '').' '.($appointment->client_surname ?? '')),
                        'client_email' => $appointment->client_email ?? '',
                        'client_phone' => $appointment->client_phone ?? '',
                        'appointment_id' => $appointment->id,
                    ],
                ];

                $existingKeys[$key] = true;
            }
        }

        // Google events are visible only to the owning professional. Everyone else
        // just loses the overlapping slots (handled above) so titles stay private.
        if ($isOwner) {
            foreach ($externalEvents as $event) {
                $events[] = $event->toCalendarEvent();
            }
        }

        return response()->json([
            'events' => $events,
            'timezone' => config('app.timezone'),
            'server_now' => now()->toIso8601String(),
        ]);
    }

    /**
     * Public available slots for a single date (client booking flow).
     * Returns 30-minute slots (01:00, 01:30, 02:00, 02:30, ...) when availability spans hours.
     */
    public function publicAvailableSlots(Request $request, string $username)
    {
        $professional = User::where('username', $username)
            ->where('user_type', 3)
            ->firstOrFail();

        $request->validate([
            'service_id' => 'required|exists:services,id',
            'date' => 'required|date',
        ]);

        $service = Service::where('id', $request->service_id)
            ->where('user_id', $professional->id)
            ->where('is_active', true)
            ->firstOrFail();

        $date = Carbon::parse($request->date);
        $dateStr = $date->toDateString();

        $availabilities = ServiceAvailability::where('service_id', $service->id)
            ->whereDate('availability_date', $dateStr)
            ->where('is_active', true)
            ->orderBy('start_time')
            ->get();

        $appointmentsForDate = Appointment::where('professional_id', $professional->id)
            ->whereDate('appointment_date', $dateStr)
            ->whereIn('status', ['pending', 'confirmed'])
            ->get();

        $externalEvents = ExternalCalendarEvent::blockingOnDate((int) $professional->id, $dateStr);

        $overlaps = function ($segStartM, $segEndM) use ($appointmentsForDate, $externalEvents, $dateStr) {
            foreach ($appointmentsForDate as $apt) {
                $dur = (int) ($apt->duration_minutes ?? 30);
                $aptStartM = (int) $apt->appointment_time->format('H') * 60 + (int) $apt->appointment_time->format('i');
                $aptEndM = $aptStartM + $dur;
                if (Appointment::rangesOverlap($segStartM, $segEndM, $aptStartM, $aptEndM)) {
                    return true;
                }
            }
            foreach ($externalEvents as $event) {
                $range = $event->minuteRangeOnDate($dateStr);
                if ($range && Appointment::rangesOverlap($segStartM, $segEndM, $range[0], $range[1])) {
                    return true;
                }
            }

            return false;
        };

        $slots = [];
        $now = now();
        foreach ($availabilities as $availability) {
            $start = Carbon::parse($dateStr.' '.$availability->start_time->format('H:i:s'));
            $end = Carbon::parse($dateStr.' '.$availability->end_time->format('H:i:s'));
            $current = $start->copy();
            $clockDurationM = $start->diffInMinutes($end);
            $slotDurationPref = (int) ($availability->slot_duration_minutes ?? 60);
            $availabilityDurationM = max($clockDurationM, $slotDurationPref >= 60 ? 60 : $clockDurationM);

            /* Respect slot_duration_minutes: 30 = only 30-min slots; 60 = 1h when full hour free */
            while ($current->lt($end)) {
                if ($current->lte($now)) {
                    $current->addMinutes(30);

                    continue;
                }

                $slotTime = $current->format('H:i');
                $startM = (int) $current->format('H') * 60 + (int) $current->format('i');
                $end30M = $startM + 30;
                $end60M = $startM + 60;
                $remaining = $current->diffInMinutes($end);

                $booked30 = $overlaps($startM, $end30M);
                $secondHalfFree = ! $overlaps($startM + 30, $end60M);
                $fullHourOk = $slotDurationPref >= 60 && ($remaining >= 59 || $current->copy()->addMinutes(60)->lte($end));
                $booked60 = $fullHourOk && ! $overlaps($startM, $end60M);

                if ($booked60) {
                    $slots[] = [
                        'time' => $slotTime,
                        'display' => $current->format('h:i A').' (1 hour)',
                        'duration_minutes' => 60,
                    ];
                    $current->addMinutes(60);

                    continue;
                }
                if (! $booked30 && $remaining >= 30) {
                    $slots[] = [
                        'time' => $slotTime,
                        'display' => $current->format('h:i A'),
                        'duration_minutes' => 30,
                    ];
                }
                if ($booked30 && $secondHalfFree && $current->copy()->addMinutes(30)->lt($end)) {
                    $half = $current->copy()->addMinutes(30);
                    if ($half->gt($now)) {
                        $slots[] = [
                            'time' => $half->format('H:i'),
                            'display' => $half->format('h:i A'),
                            'duration_minutes' => 30,
                        ];
                    }
                }
                $current->addMinutes(30);
            }
        }

        return response()->json(['slots' => $slots]);
    }
}
