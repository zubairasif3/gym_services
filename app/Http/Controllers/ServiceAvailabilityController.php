<?php

namespace App\Http\Controllers;

use App\Models\ServiceAvailability;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ServiceAvailabilityController extends Controller
{
    /**
     * Display a listing of availabilities for a service
     */
    public function index(Request $request)
    {
        $request->validate([
            'service_id' => 'required|exists:services,id',
        ]);

        $service = Service::findOrFail($request->service_id);

        if ($service->user_id !== Auth::id() || Auth::user()->user_type !== 3) {
            return response()->json(['error' => 'Unauthorized.'], 403);
        }

        $availabilities = ServiceAvailability::where('service_id', $service->id)
            ->orderBy('availability_date')
            ->orderBy('start_time')
            ->get()
            ->groupBy(fn ($a) => $a->availability_date->format('Y-m-d'));

        return response()->json(['availabilities' => $availabilities]);
    }

    /**
     * Store a newly created availability
     */
    public function store(Request $request)
    {
        $request->validate([
            'service_id' => 'required|exists:services,id',
            'availability_date' => 'required|date',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
            'is_active' => 'boolean',
        ]);

        $service = Service::findOrFail($request->service_id);

        if ($service->user_id !== Auth::id() || Auth::user()->user_type !== 3) {
            return response()->json(['error' => 'Unauthorized.'], 403);
        }

        /* Overlap: ranges overlap only if newStart < existingEnd AND newEnd > existingStart (touching at boundary = no overlap) */
        $overlapping = ServiceAvailability::where('service_id', $service->id)
            ->whereDate('availability_date', $request->availability_date)
            ->where('is_active', true)
            ->whereRaw('start_time < ? AND end_time > ?', [$request->end_time, $request->start_time])
            ->exists();

        if ($overlapping) {
            return response()->json(['error' => 'This time slot overlaps with existing availability for this date.'], 422);
        }

        if (! ServiceAvailability::canCreateSlot($service->id, $request->availability_date, $request->start_time, $request->end_time)) {
            return response()->json(['error' => 'Maximum one 1-hour slot or two 30-minute slots per hour for this service and date.'], 422);
        }

        $slotDurationMinutes = (int) ($request->input('slot_duration_minutes')
            ?: Carbon::parse('1970-01-01 ' . $request->start_time)->diffInMinutes(Carbon::parse('1970-01-01 ' . $request->end_time)));
        // Normalize near-hour end-of-day spans (23:00–23:59) to the intended duration.
        if ($request->filled('intended_duration_minutes')) {
            $slotDurationMinutes = (int) $request->intended_duration_minutes;
        } elseif ($slotDurationMinutes === 59) {
            $slotDurationMinutes = 60;
        }

        $availability = ServiceAvailability::create([
            'service_id' => $service->id,
            'availability_date' => $request->availability_date,
            'start_time' => $request->start_time,
            'end_time' => $request->end_time,
            'slot_duration_minutes' => $slotDurationMinutes,
            'is_active' => $request->is_active ?? true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Availability created successfully.',
            'availability' => $availability,
        ]);
    }

    /**
     * Store one or more availabilities with optional repeat (daily/weekly until end date).
     */
    public function storeWithRepeat(Request $request)
    {
        $request->validate([
            'service_id' => 'required|exists:services,id',
            'availability_date' => 'required|date',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
            'is_active' => 'boolean',
            'repeat_type' => 'required|in:none,daily,weekly',
            'repeat_end_date' => [
                'required_if:repeat_type,daily,weekly',
                'date',
                'after_or_equal:availability_date',
                function (string $attr, $value, \Closure $fail) use ($request) {
                    $start = Carbon::parse($request->availability_date);
                    $end = Carbon::parse($value);
                    if ($start->diffInMonths($end) > 6) {
                        $fail('Repeat end date must be within 6 months of the start date.');
                    }
                },
            ],
        ]);

        $service = Service::findOrFail($request->service_id);

        if ($service->user_id !== Auth::id() || Auth::user()->user_type !== 3) {
            return response()->json(['error' => 'Unauthorized.'], 403);
        }

        $repeatType = $request->input('repeat_type', 'none');
        if ($repeatType === 'none') {
            $overlapping = ServiceAvailability::where('service_id', $service->id)
                ->whereDate('availability_date', $request->availability_date)
                ->where('is_active', true)
                ->whereRaw('start_time < ? AND end_time > ?', [$request->end_time, $request->start_time])
                ->exists();

            if ($overlapping) {
                return response()->json(['error' => 'This time slot overlaps with existing availability for this date.'], 422);
            }

            if (! ServiceAvailability::canCreateSlot($service->id, $request->availability_date, $request->start_time, $request->end_time)) {
                return response()->json(['error' => 'Maximum two 30-minute slots per hour for this service and date.'], 422);
            }

            $slotDurationMinutes = (int) ($request->input('intended_duration_minutes')
                ?: Carbon::parse('1970-01-01 ' . $request->start_time)->diffInMinutes(Carbon::parse('1970-01-01 ' . $request->end_time)));
            if ($slotDurationMinutes === 59) {
                $slotDurationMinutes = 60;
            }

            $availability = ServiceAvailability::create([
                'service_id' => $service->id,
                'availability_date' => $request->availability_date,
                'start_time' => $request->start_time,
                'end_time' => $request->end_time,
                'slot_duration_minutes' => $slotDurationMinutes,
                'is_active' => $request->is_active ?? true,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Availability created successfully.',
                'created' => 1,
                'availability' => $availability,
            ]);
        }

        $startDate = Carbon::parse($request->availability_date);
        $endDate = Carbon::parse($request->repeat_end_date);
        $dates = [];
        $current = $startDate->copy();
        $step = $repeatType === 'weekly' ? 7 : 1;
        while ($current->lte($endDate)) {
            $dates[] = $current->toDateString();
            $current->addDays($step);
        }

        DB::beginTransaction();
        try {
            $created = 0;
            foreach ($dates as $dateStr) {
                if (! ServiceAvailability::canCreateSlot($service->id, $dateStr, $request->start_time, $request->end_time)) {
                    continue;
                }
                $slotDurationMinutes = Carbon::parse('1970-01-01 ' . $request->start_time)->diffInMinutes(Carbon::parse('1970-01-01 ' . $request->end_time));
                ServiceAvailability::create([
                    'service_id' => $service->id,
                    'availability_date' => $dateStr,
                    'start_time' => $request->start_time,
                    'end_time' => $request->end_time,
                    'slot_duration_minutes' => $slotDurationMinutes,
                    'is_active' => $request->is_active ?? true,
                ]);
                $created++;
            }
            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Availability created for {$created} date(s) successfully.",
                'created' => $created,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Failed to create availability.'], 500);
        }
    }

    /**
     * Update availability
     */
    public function update(Request $request, ServiceAvailability $serviceAvailability)
    {
        $request->validate([
            'availability_date' => 'sometimes|date',
            'start_time' => 'sometimes|date_format:H:i',
            'end_time' => 'sometimes|date_format:H:i',
            'is_active' => 'boolean',
        ]);

        if ($request->has('end_time') && $request->has('start_time') && $request->end_time <= $request->start_time) {
            return response()->json(['error' => 'End time must be after start time.'], 422);
        }

        if ($serviceAvailability->service->user_id !== Auth::id() || Auth::user()->user_type !== 3) {
            return response()->json(['error' => 'Unauthorized.'], 403);
        }

        if ($request->has('availability_date') || $request->has('start_time') || $request->has('end_time')) {
            $date = $request->availability_date ?? $serviceAvailability->availability_date->format('Y-m-d');
            $startTime = $request->start_time ?? $serviceAvailability->start_time->format('H:i');
            $endTime = $request->end_time ?? $serviceAvailability->end_time->format('H:i');

            // Adjacent slots (10:00–11:00 and 11:00–12:00) must NOT collide:
            // overlap only when newStart < existingEnd AND newEnd > existingStart.
            $overlapping = ServiceAvailability::where('service_id', $serviceAvailability->service_id)
                ->where('id', '!=', $serviceAvailability->id)
                ->whereDate('availability_date', $date)
                ->where('is_active', true)
                ->whereRaw('start_time < ? AND end_time > ?', [$endTime, $startTime])
                ->exists();

            if ($overlapping) {
                return response()->json(['error' => 'This time slot overlaps with existing availability for this date.'], 422);
            }
        }

        $updateData = $request->only(['availability_date', 'start_time', 'end_time', 'is_active']);
        if ($request->has('start_time') || $request->has('end_time')) {
            $startTime = $request->start_time ?? $serviceAvailability->start_time->format('H:i');
            $endTime = $request->end_time ?? $serviceAvailability->end_time->format('H:i');
            $updateData['slot_duration_minutes'] = Carbon::parse('1970-01-01 ' . $startTime)->diffInMinutes(Carbon::parse('1970-01-01 ' . $endTime));
        }
        $serviceAvailability->update($updateData);

        return response()->json([
            'success' => true,
            'message' => 'Availability updated successfully.',
            'availability' => $serviceAvailability->fresh(),
        ]);
    }

    /**
     * Remove availability
     */
    public function destroy(ServiceAvailability $serviceAvailability)
    {
        if ($serviceAvailability->service->user_id !== Auth::id() || Auth::user()->user_type !== 3) {
            return response()->json(['error' => __('web.booking.unauthorized')], 403);
        }

        if ($serviceAvailability->hasActiveAppointments()) {
            return response()->json([
                'error' => __('web.booking.cannot_delete_availability_with_bookings'),
            ], 422);
        }

        $serviceAvailability->delete();

        return response()->json([
            'success' => true,
            'message' => __('web.booking.availability_deleted'),
        ]);
    }

    /**
     * Replicate availability to multiple dates
     */
    public function replicate(Request $request)
    {
        $request->validate([
            'service_id' => 'required|exists:services,id',
            'source_date' => 'required|date',
            'source_start_time' => 'required|date_format:H:i',
            'source_end_time' => 'required|date_format:H:i',
            'target_dates' => 'required|array|min:1',
            'target_dates.*' => 'date',
        ]);

        $service = Service::findOrFail($request->service_id);

        if ($service->user_id !== Auth::id() || Auth::user()->user_type !== 3) {
            return response()->json(['error' => 'Unauthorized.'], 403);
        }

        DB::beginTransaction();
        try {
            $created = 0;
            $targetDates = array_unique($request->target_dates);
            $slotDurationMinutes = Carbon::parse('1970-01-01 ' . $request->source_start_time)->diffInMinutes(Carbon::parse('1970-01-01 ' . $request->source_end_time));

            foreach ($targetDates as $targetDate) {
                $dateStr = Carbon::parse($targetDate)->toDateString();
                if (! ServiceAvailability::canCreateSlot($service->id, $dateStr, $request->source_start_time, $request->source_end_time)) {
                    continue;
                }
                ServiceAvailability::create([
                    'service_id' => $service->id,
                    'availability_date' => $dateStr,
                    'start_time' => $request->source_start_time,
                    'end_time' => $request->source_end_time,
                    'slot_duration_minutes' => $slotDurationMinutes,
                    'is_active' => true,
                ]);
                $created++;
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Availability replicated to {$created} date(s) successfully.",
                'created' => $created,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Failed to replicate availability.'], 500);
        }
    }

    /**
     * Bulk create availabilities for multiple dates with same time slot
     */
    public function bulkCreate(Request $request)
    {
        $request->validate([
            'service_id' => 'required|exists:services,id',
            'dates' => 'required|array|min:1',
            'dates.*' => 'date',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
        ]);

        $service = Service::findOrFail($request->service_id);

        if ($service->user_id !== Auth::id() || Auth::user()->user_type !== 3) {
            return response()->json(['error' => 'Unauthorized.'], 403);
        }

        DB::beginTransaction();
        try {
            $created = 0;
            $dates = array_unique($request->dates);
            $slotDurationMinutes = Carbon::parse('1970-01-01 ' . $request->start_time)->diffInMinutes(Carbon::parse('1970-01-01 ' . $request->end_time));

            foreach ($dates as $date) {
                $dateStr = Carbon::parse($date)->toDateString();
                if (! ServiceAvailability::canCreateSlot($service->id, $dateStr, $request->start_time, $request->end_time)) {
                    continue;
                }
                ServiceAvailability::create([
                    'service_id' => $service->id,
                    'availability_date' => $dateStr,
                    'start_time' => $request->start_time,
                    'end_time' => $request->end_time,
                    'slot_duration_minutes' => $slotDurationMinutes,
                    'is_active' => true,
                ]);
                $created++;
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Availability created for {$created} date(s) successfully.",
                'created' => $created,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Failed to create availability.'], 500);
        }
    }

}
