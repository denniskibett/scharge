{{-- resources/views/partials/dashboard/property-manager.blade.php --}}
@extends('layouts.app')

@section('title', 'Property Manager Dashboard')

@section('content')
<div x-data="propertyManagerDashboard()" x-init="init()">
    <div>
        @php $onboardingGuide = auth()->user()->company_id ? \App\Support\OnboardingGuide::for(auth()->user()) : null; @endphp
        @if ($onboardingGuide && $onboardingGuide->showOnDashboard())
            @include('partials.onboarding-guide', ['guide' => $onboardingGuide])
        @endif
        
        {{-- Overview: same design for every role (App\Support\DashboardHero) --}}
        @include('partials.dashboard.hero')

        <!-- Stats Cards -->
        @include('partials.card.card-dashboard', ['cardData' => array_merge($stats, ['user_role' => 'property_manager'])])
        @include('partials.dashboard.analytics-summary')

        <!-- Tabs -->
        <div class="mt-6">
            <div class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                <div class="border-b border-gray-200 px-5 pt-4 dark:border-gray-800">
                    <div class="flex flex-wrap gap-2">
                        <button @click="activeTab = 'readings'" :class="activeTab === 'readings' ? 'border-indigo-500 text-indigo-600 dark:text-indigo-400 border-b-2 -mb-px' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400'" class="px-4 py-2 text-sm font-medium transition-colors">
                            Water Readings
                        </button>
                        <button @click="activeTab = 'vacant'" :class="activeTab === 'vacant' ? 'border-indigo-500 text-indigo-600 dark:text-indigo-400 border-b-2 -mb-px' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400'" class="px-4 py-2 text-sm font-medium transition-colors">
                            Long Term Vacant ({{ collect($roleData['longTermVacant'] ?? [])->count() }})
                        </button>
                        <button @click="activeTab = 'maintenance'" :class="activeTab === 'maintenance' ? 'border-indigo-500 text-indigo-600 dark:text-indigo-400 border-b-2 -mb-px' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400'" class="px-4 py-2 text-sm font-medium transition-colors">
                            Maintenance ({{ collect($roleData['maintenanceRequests'] ?? [])->count() }})
                        </button>
                    </div>
                </div>
                
                <div class="p-5">
                    <div x-show="activeTab === 'readings'">
                        @include('partials.table.table-readings', ['readings' => $roleData['recentReadings'] ?? [], 'showActions' => true, 'showConsumption' => true])
                    </div>
                    <div x-show="activeTab === 'vacant'">
                        @include('partials.table.table-units', ['units' => $roleData['longTermVacant'] ?? []])
                    </div>
                    <div x-show="activeTab === 'maintenance'">
                        @include('partials.table.table-maintenance', ['requests' => $roleData['maintenanceRequests'] ?? []])
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function propertyManagerDashboard() {
    return {
        activeTab: 'readings',
        currentDate: new Date().toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }),
        
        init() {
            console.log('Property Manager Dashboard loaded');
        }
    };
}
</script>
@endsection