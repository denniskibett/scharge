{{-- resources/views/partials/dashboard/maintenance.blade.php --}}
@extends('layouts.app')

@section('title', 'Maintenance Dashboard')

@section('content')
<div x-data="maintenanceDashboard()" x-init="init()">
    <div>
        
        {{-- Overview: same design for every role (App\Support\DashboardHero) --}}
        @include('partials.dashboard.hero')

        {{-- @include('partials.card.card-dashboard', ['cardData' => array_merge($stats, ['user_role' => 'maintenance_staff'])]) --}}

         <!-- Tabs -->
         <div class="mt-6">
             <div class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                 <div class="border-b border-gray-200 px-5 pt-4 dark:border-gray-800">
                     <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">My Maintenance Tasks</h3>
                     <p class="text-sm text-gray-500 dark:text-gray-400">Tasks assigned to you for maintenance and repairs</p>

        <!-- Tabs -->
        <div class="mt-6">
            <div class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
                <div class="border-b border-gray-200 px-5 pt-4 dark:border-gray-800">
                    <div class="flex flex-wrap gap-2">
                        <button @click="activeTab = 'open'" :class="activeTab === 'open' ? 'border-orange-500 text-orange-600 dark:text-orange-400 border-b-2 -mb-px' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400'" class="px-4 py-2 text-sm font-medium transition-colors">
                            Open ({{ $roleData['openRequests']->count() ?? 0 }})
                        </button>
                        <button @click="activeTab = 'in_progress'" :class="activeTab === 'in_progress' ? 'border-orange-500 text-orange-600 dark:text-orange-400 border-b-2 -mb-px' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400'" class="px-4 py-2 text-sm font-medium transition-colors">
                            In Progress ({{ $roleData['inProgressRequests']->count() ?? 0 }})
                        </button>
                        <button @click="activeTab = 'completed'" :class="activeTab === 'completed' ? 'border-orange-500 text-orange-600 dark:text-orange-400 border-b-2 -mb-px' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400'" class="px-4 py-2 text-sm font-medium transition-colors">
                            Completed ({{ $roleData['completedRequests']->count() ?? 0 }})
                        </button>
                        <button @click="activeTab = 'all'" :class="activeTab === 'all' ? 'border-orange-500 text-orange-600 dark:text-orange-400 border-b-2 -mb-px' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400'" class="px-4 py-2 text-sm font-medium transition-colors">
                            All ({{ $roleData['allRequests']->count() ?? 0 }})
                        </button>
                    </div>
                </div>
                
                <div class="p-5">
                    <div x-show="activeTab === 'open'">
                        @include('partials.table.table-maintenance', ['requests' => $roleData['openRequests'] ?? []])
                    </div>
                    <div x-show="activeTab === 'in_progress'">
                        @include('partials.table.table-maintenance', ['requests' => $roleData['inProgressRequests'] ?? []])
                    </div>
                    <div x-show="activeTab === 'completed'">
                        @include('partials.table.table-maintenance', ['requests' => $roleData['completedRequests'] ?? []])
                    </div>
                    <div x-show="activeTab === 'all'">
                        @include('partials.table.table-maintenance', ['requests' => $roleData['allRequests'] ?? []])
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function maintenanceDashboard() {
    return {
        activeTab: 'open',
        currentDate: new Date().toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }),
        
        init() {
            console.log('Maintenance Dashboard loaded');
            console.log('Open requests:', {{ $roleData['openRequests']->count() ?? 0 }});
        }
    };
}
</script>
@endsection