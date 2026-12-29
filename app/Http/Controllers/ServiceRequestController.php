<?php

namespace App\Http\Controllers;

use App\Models\ServiceRequest;
use App\Services\Leads\LeadRecorder;
use App\Support\TrafficSource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ServiceRequestController extends Controller
{
    public function create(): View
    {
        return view('market.hire-us');
    }

    public function store(Request $request, LeadRecorder $leads): RedirectResponse
    {
        $data = $request->validate([
            'project_type' => ['required', 'in:customization,installation,custom_build'],
            'budget_range' => ['nullable', 'string', 'max:100'],
            'message' => ['required', 'string', 'max:5000'],
            'contact_name' => [Rule::requiredIf(auth()->guest()), 'nullable', 'string', 'max:255'],
            'contact_email' => [Rule::requiredIf(auth()->guest()), 'nullable', 'email', 'max:255'],
        ]);

        $serviceRequest = ServiceRequest::create([
            'customer_id' => auth()->id(),
            'contact_name' => auth()->user()->name ?? $data['contact_name'] ?? null,
            'contact_email' => auth()->user()->email ?? $data['contact_email'] ?? null,
            'project_type' => $data['project_type'],
            'budget_range' => $data['budget_range'] ?? null,
            'message' => $data['message'],
        ] + TrafficSource::attributes($request));

        $leads->recordSafely($serviceRequest->contact_email, 'enquiry', $serviceRequest->contact_name, $request->user(), TrafficSource::attributes($request));

        return back()->with('ga_event', ['generate_lead', ['lead_type' => $data['project_type']]])->with('status', 'Thanks — the studio will send a quote within 24 hours.');
    }
}
