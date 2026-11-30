{{-- resources/views/dashboard/admin.blade.php --}}
@extends('layouts.app')

@section('title', 'Admin Dashboard - ' . ($company->name ?? 'Property Management'))

@section('content')
<div x-data="adminDashboard()" x-init="init()">
    <div>
        
        {{-- Overview: same design for every role (App\Support\DashboardHero) --}}
        @include('partials.dashboard.hero')

        @php $onboardingGuide = auth()->user()->company_id ? \App\Support\OnboardingGuide::for(auth()->user()) : null; @endphp
        @if ($onboardingGuide && $onboardingGuide->showOnDashboard())
            @include('partials.onboarding-guide', ['guide' => $onboardingGuide])
        @endif

        <!-- Stats Cards (6 cards as before, but company-specific) -->
        @include('partials.card.card-dashboard', ['cardData' => array_merge($stats, ['user_role' => 'admin'])])
        @include('partials.dashboard.analytics-summary')


        <!-- Tab Content -->
        <div class="mt-6">
            <div class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                <div class="border-b border-gray-200 px-5 pt-4 dark:border-gray-800">
                    <div class="flex flex-wrap gap-2">
                        <button @click="activeTab = 'invoices'" :class="activeTab === 'invoices' ? 'border-blue-500 text-blue-600 dark:text-blue-400 border-b-2 -mb-px' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400'" class="px-4 py-2 text-sm font-medium transition-colors">
                            Recent Invoices
                        </button>
                        <button @click="activeTab = 'payments'" :class="activeTab === 'payments' ? 'border-blue-500 text-blue-600 dark:text-blue-400 border-b-2 -mb-px' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400'" class="px-4 py-2 text-sm font-medium transition-colors">
                            Recent Payments
                        </button>
                        <button @click="activeTab = 'readings'" :class="activeTab === 'readings' ? 'border-blue-500 text-blue-600 dark:text-blue-400 border-b-2 -mb-px' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400'" class="px-4 py-2 text-sm font-medium transition-colors">
                            Water Readings
                        </button>
                        <button @click="activeTab = 'analytics'" :class="activeTab === 'analytics' ? 'border-blue-500 text-blue-600 dark:text-blue-400 border-b-2 -mb-px' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400'" class="px-4 py-2 text-sm font-medium transition-colors">
                            Analytics
                        </button>
                    </div>
                </div>
                
                <div class="p-5">
                    <div x-show="activeTab === 'invoices'">
                        @include('partials.table.table-invoices', ['invoices' => $recentInvoices])
                    </div>
                    <div x-show="activeTab === 'payments'">
                        @include('partials.table.table-payments', ['payments' => $recentPayments])
                    </div>
                    <div x-show="activeTab === 'readings'">
                        @include('partials.table.table-readings', ['readings' => $waterReadings])
                    </div>
                    <div x-show="activeTab === 'analytics'">
                        @include('partials.chart.revenue-chart', ['monthlyRevenue' => $monthlyRevenue])
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function adminDashboard() {
    return {
        activeTab: 'invoices',
        currentDate: new Date().toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }),
        
        init() {
            console.log('Admin Dashboard loaded');
        }
    };
}
</script>
@endsection