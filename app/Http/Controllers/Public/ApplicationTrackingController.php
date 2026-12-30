<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Application;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ApplicationTrackingController extends Controller
{
    public function show(): View
    {
        return view('public.track');
    }

    public function search(Request $request): View|RedirectResponse
    {
        $validated = $request->validate([
            'reference_number' => ['required', 'string', 'max:30'],
            'identifier' => ['required', 'string', 'max:100'],
        ]);

        // People paste references with stray spaces or type them in lower case.
        $reference = strtoupper(trim($validated['reference_number']));

        $application = Application::with(['applicant', 'vacancy.institution'])
            ->where('reference_number', $reference)
            ->first();

        // One answer for "no such reference" and "wrong email/phone", so the form
        // can't be used to find out which reference numbers exist.
        if (! $application || ! $this->identifierMatches($application, $validated['identifier'])) {
            return back()->withErrors(['reference_number' => __('applications.track_no_match')])->withInput();
        }

        return view('public.track', compact('application'));
    }

    private function identifierMatches(Application $application, string $identifier): bool
    {
        $identifier = strtolower(trim($identifier));
        $email = strtolower(trim((string) ($application->applicant->email ?? '')));
        $phone = $this->normalizePhone((string) ($application->applicant->phone ?? ''));

        if ($email !== '' && hash_equals($email, $identifier)) {
            return true;
        }

        return $phone !== '' && hash_equals($phone, $this->normalizePhone($identifier));
    }

    /** 0911…, 911…, 251911… and +251911… are the same Ethiopian number. */
    private function normalizePhone(string $value): string
    {
        $digits = (string) preg_replace('/\D/', '', $value);

        if (preg_match('/^0?(9\d{8})$/', $digits, $m) === 1 || preg_match('/^251(9\d{8})$/', $digits, $m) === 1) {
            return '+251'.$m[1];
        }

        return trim($value);
    }
}
