<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Inertia\Inertia;
use Illuminate\Support\Str;

class MemberController extends Controller
{
    public function index(Request $request)
    {
        $query = User::where('type', 'member')
            ->with('profile');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('kyc_status')) {
            $query->whereHas('profile', function ($q) use ($request) {
                $q->where('kyc_status', $request->kyc_status);
            });
        }

        $sortField = $request->input('sortField', 'created_at');
        $sortDirection = $request->input('sortDirection', 'desc');

        $allowedSorts = ['name', 'email', 'status', 'created_at'];
        if (in_array($sortField, $allowedSorts)) {
            $query->orderBy($sortField, $sortDirection);
        }

        $members = $query->paginate($request->input('perPage', 20))->withQueryString();

        return Inertia::render('admin/members/index', [
            'members' => $members,
            'filters' => $request->only(['search', 'status', 'kyc_status', 'sortField', 'sortDirection', 'perPage']),
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
        ]);

        $firstName = Str::before($request->name, ' ');
        
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($firstName . '1234'),
            'type' => 'member',
            'status' => 'active',
            'requires_password_change' => true,
        ]);

        $user->profile()->create([
            'kyc_status' => 'pending',
        ]);

        return back()->with('success', 'Member created successfully.');
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:10240',
        ]);

        $file = $request->file('file');
        
        $handle = fopen($file->getPathname(), 'r');
        $header = fgetcsv($handle, 1000, ',');
        
        if (!$header) {
            return back()->with('error', 'Invalid CSV file format.');
        }
        
        $header = array_map('strtolower', $header);
        $header = array_map('trim', $header);
        
        $nameIndex = array_search('name', $header);
        $emailIndex = array_search('email', $header);
        
        if ($nameIndex === false || $emailIndex === false) {
            fclose($handle);
            return back()->with('error', 'CSV must contain "Name" and "Email" columns.');
        }

        $imported = 0;
        
        while (($row = fgetcsv($handle, 1000, ',')) !== false) {
            $name = trim($row[$nameIndex] ?? '');
            $email = trim($row[$emailIndex] ?? '');
            
            if (!$name || !$email) continue;
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) continue;
            if (User::where('email', $email)->exists()) continue;

            $firstName = Str::before($name, ' ');
            
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($firstName . '1234'),
                'type' => 'member',
                'status' => 'active',
                'requires_password_change' => true,
            ]);

            $user->profile()->create([
                'kyc_status' => 'pending',
            ]);
            
            $imported++;
        }
        
        fclose($handle);

        return back()->with('success', "Successfully imported {$imported} members.");
    }

    public function show(User $member)
    {
        $member->load('profile');

        return Inertia::render('admin/members/show', [
            'member' => $member,
        ]);
    }

    public function verifyKyc(Request $request, User $member)
    {
        $request->validate([
            'status' => 'required|in:verified,rejected',
        ]);

        if (! $member->profile) {
            return back()->with('error', 'Member does not have a KYC profile.');
        }

        $member->profile->update([
            'kyc_status' => $request->status,
        ]);

        return back()->with('success', 'KYC status updated successfully.');
    }
}
