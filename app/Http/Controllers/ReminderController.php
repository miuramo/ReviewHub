<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class ReminderController extends Controller
{
    public function index()
    {
        if (!auth()->user()->can('role_any', 'admin|ec')) return abort(403);

        $warnings_submits = \App\Models\Submit::all()->map(function ($submit) {
            return [
                'submit' => $submit,
                'warnings' => $submit->warningsForReminder(),
            ];
        })->filter(function ($item) {
            return !empty($item['warnings']);
        });

        $warning_aecmetaassign = \App\Models\Paper::all()->map(function ($paper) {
            return [
                'paper' => $paper,
                'warnings' => $paper->warningsForReminder(),
            ];
        })->filter(function ($item) {
            return !empty($item['warnings']);
        });

        return view('reminder.index', compact('warnings_submits', 'warning_aecmetaassign'));
    }
    //
    
}
