<?php

namespace App\Http\Controllers\Professional;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProfessionalProfileController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $professional = $user->psychologyProfessional;

        if (! $professional) {
            abort(403, 'No psychology professional profile found for this account.');
        }

        return view('professional.profile', compact('user', 'professional'));
    }

    public function update(Request $request)
    {
        $user = Auth::user();
        $professional = $user->psychologyProfessional;

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id . ',id',
            'specialization' => 'nullable|string|max:255',
            'license_number' => 'nullable|string|max:50',
            'phone' => 'nullable|string|max:20',
        ]);

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
        ]);

        $professional->update([
            'email' => $validated['email'],
            'specialization' => $validated['specialization'] ?? null,
            'license_number' => $validated['license_number'] ?? null,
            'phone' => $validated['phone'] ?? null,
        ]);

        return redirect()->route('professional.profile')
            ->with('success', 'Profile updated successfully.');
    }

    /** Weekly hours (shown to Advisers when they choose a Professional) and the maximum caseload. */
    public function updateSchedule(Request $request)
    {
        $rules = ['max_caseload' => 'nullable|integer|min:1|max:100'];
        foreach (array_keys(\App\Models\PsychologyProfessional::DAYS) as $day) {
            $rules["days.$day.on"] = 'nullable|boolean';
            $rules["days.$day.start"] = "nullable|required_if_accepted:days.$day.on|date_format:H:i";
            $rules["days.$day.end"] = "nullable|required_if_accepted:days.$day.on|date_format:H:i|after:days.$day.start";
        }
        $validated = $request->validate($rules, ['days.*.end.after' => 'The end time must be after the start time.', 'days.*.*.required_if_accepted' => 'Enter a start and end time for each day you work.']);
        $hours = [];
        foreach (array_keys(\App\Models\PsychologyProfessional::DAYS) as $day) {
            if (! empty($validated['days'][$day]['on'])) {
                $hours[$day] = ['start' => $validated['days'][$day]['start'], 'end' => $validated['days'][$day]['end']];
            }
        }
        Auth::user()->psychologyProfessional->update(['weekly_availability' => $hours ?: null, 'max_caseload' => $validated['max_caseload'] ?? null]);

        return redirect()->route('professional.profile')->with('success', 'Weekly hours and caseload saved.');
    }

    public function updateAvailability(Request $request)
    {
        $request->validate([
            'is_available' => 'required|boolean',
        ]);

        $professional = Auth::user()->psychologyProfessional;

        $professional->update([
            'is_available' => $request->boolean('is_available'),
        ]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'is_available' => $professional->is_available]);
        }

        return redirect()->back()
            ->with('success', 'Availability status updated.');
    }
}
