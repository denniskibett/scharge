{{-- resources/views/partials/dashboard/cleaning-staff.blade.php --}}
@extends('layouts.app')

@section('title', 'Cleaning Staff Dashboard')

@section('content')
<div x-data="cleaningStaffDashboard()" x-init="init()">
    <div>
        
        {{-- Overview: same design for every role (App\Support\DashboardHero) --}}
        @include('partials.dashboard.hero')

        <!-- Cleaning Tasks Table -->
        <div class="mt-6">
            <div class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                <div class="border-b border-gray-200 px-5 pt-4 dark:border-gray-800">
                    <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">My Cleaning Tasks</h3>
                    <p class="text-sm text-gray-500 dark:text-gray-400">Tasks assigned to you for cleaning and maintenance</p>
                </div>
                <div class="p-5">
                    @include('partials.table.table-cleaning', ['tasks' => $roleData['cleaningTasks'] ?? []])
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function cleaningStaffDashboard() {
    return {
        currentDate: new Date().toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }),
        
        init() {
            console.log('Cleaning Staff Dashboard loaded');
        }
    };
}
</script>
@endsection