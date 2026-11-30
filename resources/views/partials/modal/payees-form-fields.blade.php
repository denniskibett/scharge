{{-- Fields for adding / editing a supplier, staff member or utility (payees-create-modal, payees-edit-modal).
     Binds to Alpine formData. Supplier fields (contact, category, how to pay, notes, active) show once
     database/schema/2026_11_30_suppliers.sql is applied ($supplierFields). Needs $categories and $banks. --}}
@php
  $in = 'dark:bg-dark-900 h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 py-2.5 text-sm text-gray-800 shadow-theme-xs placeholder:text-gray-400 focus:border-blue-300 focus:outline-hidden focus:ring-3 focus:ring-blue-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-white/30';
  $lb = 'mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400';
  $supplierFields = $supplierFields ?? \App\Modules\Expenses\Models\Payee::hasColumn('payment_method');
@endphp
<div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-5">
  <div>
    <label class="{{ $lb }}">Type *</label>
    <select x-model="formData.type" name="type" required class="{{ $in }}">
      <option value="">Select type</option>
      @foreach (\App\Modules\Expenses\Models\Payee::TYPES as $value => $label)
        <option value="{{ $value }}">{{ $label }}</option>
      @endforeach
    </select>
  </div>

  <div>
    <label class="{{ $lb }}" x-text="formData.type === 'staff' ? 'Full name *' : 'Business name *'">Name *</label>
    <input x-model="formData.name" type="text" name="name" required class="{{ $in }}" :placeholder="formData.type === 'staff' ? 'e.g. John Otieno' : 'e.g. Mama Njeri Hardware'" />
  </div>

  @if ($supplierFields)
  <div x-show="formData.type !== 'staff'">
    <label class="{{ $lb }}">Contact person</label>
    <input x-model="formData.contact_person" type="text" name="contact_person" class="{{ $in }}" placeholder="Who you talk to there" />
  </div>

  <div>
    <label class="{{ $lb }}">Usual expense category</label>
    <select x-model="formData.expense_category_id" name="expense_category_id" class="{{ $in }}">
      <option value="">None</option>
      @foreach ($categories ?? [] as $category)
        <option value="{{ $category->id }}">{{ $category->name }}</option>
      @endforeach
    </select>
  </div>
  @endif

  <div>
    <label class="{{ $lb }}">Phone</label>
    <input x-model="formData.phone" type="text" name="phone" class="{{ $in }}" placeholder="0712 345 678" />
  </div>

  <div>
    <label class="{{ $lb }}">Email</label>
    <input x-model="formData.email" type="email" name="email" class="{{ $in }}" placeholder="name@example.com" />
  </div>

  <div>
    <label class="{{ $lb }}">KRA PIN</label>
    <input x-model="formData.kra_pin" type="text" name="kra_pin" class="{{ $in }} uppercase" placeholder="A123456789Z" />
  </div>

  @if ($supplierFields)
  <div x-show="formData.type !== 'staff'">
    <label class="{{ $lb }}">Location</label>
    <input x-model="formData.location" type="text" name="location" class="{{ $in }}" placeholder="e.g. Kitengela" />
  </div>
  @endif

  <div x-show="formData.type === 'staff'">
    <label class="{{ $lb }}">ID number</label>
    <input x-model="formData.id_number" type="text" name="id_number" class="{{ $in }}" placeholder="National ID number" />
  </div>

  <div x-show="formData.type === 'staff'">
    <label class="{{ $lb }}">NSSF number</label>
    <input x-model="formData.nssf_number" type="text" name="nssf_number" class="{{ $in }}" />
  </div>

  <div x-show="formData.type === 'staff'">
    <label class="{{ $lb }}">SHA number</label>
    <input x-model="formData.sha_number" type="text" name="sha_number" class="{{ $in }}" />
  </div>

  @if ($supplierFields)
  <div class="md:col-span-2 border-t border-gray-200 pt-5 dark:border-gray-800">
    <h5 class="text-sm font-semibold text-gray-800 dark:text-white/90">How you pay them</h5>
    <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">Saved so you don't type it again for every payment.</p>
  </div>

  <div class="md:col-span-2">
    <label class="{{ $lb }}">Pay by</label>
    <select x-model="formData.payment_method" name="payment_method" class="{{ $in }}">
      <option value="">Not set</option>
      @foreach (\App\Modules\Expenses\Models\Payee::PAY_METHODS as $value => $label)
        <option value="{{ $value }}">{{ $label }}</option>
      @endforeach
    </select>
  </div>

  <div x-show="formData.payment_method === 'mpesa'" class="md:col-span-2">
    <label class="{{ $lb }}">M-Pesa number</label>
    <input x-model="formData.mpesa_number" type="text" name="mpesa_number" class="{{ $in }}" placeholder="Leave empty to use the phone number" />
  </div>

  <div x-show="formData.payment_method === 'paybill'">
    <label class="{{ $lb }}">Paybill number *</label>
    <input x-model="formData.paybill_number" type="text" inputmode="numeric" name="paybill_number" class="{{ $in }}" placeholder="e.g. 888880" />
  </div>
  <div x-show="formData.payment_method === 'paybill'">
    <label class="{{ $lb }}">Account number</label>
    <input x-model="formData.paybill_account" type="text" name="paybill_account" class="{{ $in }}" placeholder="Your account with them" />
  </div>

  <div x-show="formData.payment_method === 'till'" class="md:col-span-2">
    <label class="{{ $lb }}">Till number *</label>
    <input x-model="formData.till_number" type="text" inputmode="numeric" name="till_number" class="{{ $in }}" placeholder="e.g. 5123456" />
  </div>

  <div x-show="formData.payment_method === 'bank'">
    <label class="{{ $lb }}">Bank *</label>
    <select x-model="formData.bank_name" name="bank_name" class="{{ $in }}">
      <option value="">Select bank</option>
      @foreach ($banks ?? [] as $bank)
        <option value="{{ $bank }}">{{ $bank }}</option>
      @endforeach
    </select>
  </div>
  <div x-show="formData.payment_method === 'bank'">
    <label class="{{ $lb }}">Branch</label>
    <input x-model="formData.bank_branch" type="text" name="bank_branch" class="{{ $in }}" placeholder="e.g. Moi Avenue" />
  </div>
  <div x-show="formData.payment_method === 'bank'" class="md:col-span-2">
    <label class="{{ $lb }}">Account number *</label>
    <input x-model="formData.bank_account" type="text" name="bank_account" class="{{ $in }}" />
  </div>

  <div class="md:col-span-2">
    <label class="{{ $lb }}">Notes</label>
    <textarea x-model="formData.notes" name="notes" rows="3" class="{{ str_replace('h-11 ', '', $in) }}" placeholder="What they supply, terms, anything to remember"></textarea>
  </div>

  <label class="md:col-span-2 flex items-center gap-3 text-sm text-gray-700 dark:text-gray-400">
    <input x-model="formData.is_active" type="checkbox" name="is_active" class="h-4 w-4 rounded border-gray-300 text-brand-500 focus:ring-brand-500" />
    Active (show when recording expenses)
  </label>
  @endif
</div>
