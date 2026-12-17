<x-app-layout>

<div x-data="csaForm()" class="p-6 space-y-6">
        <x-slot:breadcrumb>
            <x-breadcrumb :items="[
                [
                    'label'=>'Readings'
                ],
                [
                    'label'=>'CSAs'
                ]
            ]"/>
        </x-slot:breadcrumb>

    <!-- Header -->
    <div class="flex items-center justify-between">

        <div>
            <h1 class="text-2xl font-medium text-gray-500">
                CSA Management
            </h1>

            <p class="text-xs text-gray-500">
                Manage Customer Service Agents (CSAs) and their assigned accounts.
            </p>
        </div>


        <div class="flex items-center gap-2">
        @can('readings.csas.assign')
        <a
            href="{{ route('readings.csas.bulk-assign.index') }}"
            class="btn btn-outline"
        >
            <i data-lucide="layers" class="w-4 h-4 mr-2"></i>
            Bulk Assign
        </a>
        @endcan

        @can('readings.csas.create')

            <button
                type="button"
                x-on:click="$dispatch('open-modal','create-csa')"
                class="btn btn-primary"
            >

                <i data-lucide="plus" class="w-4 h-4 mr-2"></i>

                New CSA

            </button>

        @endcan
        </div>


    </div>



 <!-- Overview -->
        <div class="card">
            <div class="text-gray-500 mb-6">
                <p class="text-gray-400 text-xs uppercase my-2">summary</p>
            </div>
            <!-- METRIC CARDS -->
            <div class=" grid grid-cols-3 gap-4">

                <!-- card total assigned accounts within current cycle-->
                <div class="stat-card hover-sweep border-primary cursor-default">
                    <div class="">
                        <h2 class="text-3xl font-bold text-primary">{{ $csasTotal  ?? 0}}</h2>
                        <p class="text-gray-500 text-xs uppercase mt-2">Total CSAs</p>
                    </div>
                    <div class="flex items-center justify-center p-4 bg-blue-100/70 rounded-full">
                        <i data-lucide="users" class="w-7 h-7 text-primary"></i>
                    </div>
                </div>

                <!-- card total read -->
                <div 
                onclick="window.location.href='{{ request()->fullUrlWithQuery(['status' => request('status') === 'withReadings' ? '' : 'withReadings']) }}'"
                class="hover-sweep cursor-pointer flex items-center justify-between bg-gray-50/70 border-t-8 border-green-500 rounded-sm px-4 py-4 hover:shadow-md transition-all duration-300 ease-in-out ">
                    <div class="">
                        <h2 class="text-3xl font-bold text-green-500">{{ $withReadings ?? 0 }}</h2>
                        <p class="text-gray-500 text-xs uppercase mt-2">With Readings</p>
                    </div>
                    <div class="flex items-center justify-center p-4 bg-green-100/70 rounded-full">
                        <i data-lucide="circle-check" class="w-7 h-7 text-green-500"></i>
                    </div>
                </div>

                <!-- card pending -->
                <div 
                onclick="window.location.href='{{ request()->fullUrlWithQuery(['status' => request('status') === 'withoutReadings' ? '' : 'withoutReadings']) }}'"
                class="hover-sweep flex items-center justify-between cursor-pointer bg-gray-50/70 border-t-8 border-amber-400 rounded-sm px-4 py-4  hover:shadow-md transition-all duration-300 ease-in-out ">
                    <div class="">
                        <h2 class="text-3xl font-bold text-amber-400">{{ $withoutReadings ?? 0 }}</h2>
                        <p class="text-gray-500 text-xs uppercase mt-2">Without Readings</p>
                    </div>
                    <div class="flex items-center justify-center p-4 bg-amber-100/70 rounded-full">
                        <i data-lucide="circle-x" class="w-7 h-7 text-amber-400"></i>
                    </div>
                </div>
            </div>
        </div>

    <!-- Table -->

    <div class="card space-y-4 overflow-hidden">
          <!-- Filter Section -->
            <form method="GET" action="{{ route('readings.csas.index') }}" class="filter-bar">
                <!-- Search by name -->
                <div class="flex items-center space-x-2 flex-1 max-w-xs">
                    <div class="relative flex-1">
                        <input 
                            type="text" 
                            id="search" 
                            name="search"
                            placeholder="Search by Name..."
                            class="filter-input w-full pl-8"
                            value="{{ request('search') }}"
                        >
                        <i data-lucide="search" class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-400"></i>
                    </div>
                </div>

                <!-- Zone Filter -->
                <div class="flex items-center space-x-2">
                    <x-searchable-select
                        id="zone_filter"
                        name="zone"
                        :options="collect($zones ?? [])->pluck('name', 'id')"
                        :selected="request('zone')"
                        empty-label="All Zones"
                        placeholder="All Zones"
                        submit-on-change
                        input-class="filter-input w-48"
                    />
                </div>

                

                <!-- Submit Button -->
                <button type="submit" class="btn btn-primary btn-sm">
                    Filter
                </button>

                <!-- Clear Filters -->
                @if(request('zone') || request('search') || request('category'))
                    <a 
                        href="{{ route('readings.csas.index') }}"
                        class="btn btn-secondary btn-sm space-x-1"
                    >
                        <i data-lucide="x" class="w-3 h-3"></i>
                        <span>Clear Filters</span>
                    </a>
                @endif

                <!-- Active Filters Count Badge -->
                @php
                    $activeFilters = collect([
                        request('zone'),
                        request('search'),
                        request('category')
                    ])->filter()->count();
                @endphp
                
                @if($activeFilters > 0)
                    <span class="text-[10px] bg-gray-100 text-gray-500 px-2 py-0.5 rounded-full">
                        {{ $activeFilters }} filter{{ $activeFilters > 1 ? 's' : '' }} active
                    </span>
                @endif

            
            </form>
        @if($csas->count() > 0)
        <table class="data-table">
            <thead>

                <tr>


                    <th>
                        Name
                    </th>


                    <th>
                        Zone
                    </th>


                    <th>
                        Readings
                    </th>


                    <th>
                        Status
                    </th>


                    <th class="text-right">
                        Actions
                    </th>


                </tr>

            </thead>
            <tbody>
                @foreach($csas as $csa)


                    <tr>



                        <!-- Name -->

                        <td class="font-medium">

                            <x-csa-link :csa="$csa" />

                        </td>





                        <!-- Zone -->

                        <td>

                            {{ $csa->activeAssignment->zone->name ?? '-' }}

                        </td>

                        
                        <td>
                            {{-- readings_count is set by the controller from one cached GROUP BY; ->readings would load every reading. --}}
                            {{ number_format($csa->readings_count ?? 0) }}
                        </td>
                        <!-- Status -->

                        <td class="uppercase">


                            @if($csa->status === 'ACTIVE')


                                <span class="px-2 py-1 text-xs font-medium bg-green-100 text-green-700 rounded">

                                    Active

                                </span>


                            @elseif($csa->status === 'SUSPENDED')


                                <span class="px-2 py-1 text-xs font-medium bg-amber-50 text-amber-600 rounded">

                                    Suspended

                                </span>


                            @else


                                <span class="px-2 py-1 text-xs font-medium bg-gray-100 text-gray-500 rounded">

                                    Inactive

                                </span>


                            @endif


                        </td>







                        <!-- Last Login -->









                        <!-- Actions -->

                        <td class="text-right space-x-2">


                    @can('readings.csas.edit')

                        <!-- Edit -->

                        <x-micro-button
                            variant="edit"

                            type="button"

                            icon="edit"

                            data-csa="{{ $csa->toJson() }}"

                            x-on:click="
                                selectCsa(JSON.parse($el.dataset.csa));
                                $dispatch('open-modal','edit-csa');
                            "

                        >
                            edit
                        </x-micro-button>
                    @endcan






                            <!-- Profile -->

                            <x-micro-button
                                variant="view"

                                href="{{ route('readings.csas.show',$csa) }}"

                                icon="user"

                            >

                                Profile

                            </x-micro-button>







                            <!-- Readings -->

                            <x-micro-button
                                variant="view"

                                href="{{ route('readings.csas.readings',$csa) }}"

                                icon="list-todo"

                            >

                                Readings

                            </x-micro-button>





                            @if($csa->activeAssignment )

                            <!-- Accounts -->

                            <x-micro-button
                                variant="view"

                                href="{{ route('readings.csas.accounts',$csa) }}"

                                icon="file-text"

                            >

                                Accounts

                            </x-micro-button>

                            @endif


                        </td>



                    </tr>



                @endforeach
            </tbody>
        </table>

        <!-- Pagination -->
        <div class="p-4">
            {{ $csas->links() }}
        </div>
        @else
            <div class="p-10 text-center">

                <div class="flex flex-col items-center space-y-3">


                    <i data-lucide="users" class="w-10 h-10 text-gray-300"></i>


                    <p class="text-gray-500 text-xs">
                        No CSAs found.
                    </p>



                </div>


            </div>
        @endif
    </div>












<!-- ======================================================
     CREATE CSA MODAL
====================================================== -->


<x-modal name="create-csa" size="md" title="Add Meter Reader (CSA)">


<div class="p-6">





<form

method="POST"

action="{{ route('readings.csas.store') }}"

class="space-y-4"


>


@csrf




<!-- Name -->

<div>

<x-input-label for="name" value="Name"/>


<x-text-input

id="name"

name="name"

type="text"

class="mt-1 block w-full"

value="{{old('name')}}"

required

autofocus

/>


<x-input-error :messages="$errors->get('name')" class="mt-2"/>


</div>







<!-- Username -->

<div>

<x-input-label for="username" value="Username"/>


<x-text-input
    id="username"
    name="username"
    type="text"
    class="mt-1 block w-full"
    value="{{old('username')}}"
    x-on:input="generateCreatePassword()"
    x-model="createUsername"
    required
/>


<x-input-error :messages="$errors->get('username')" class="mt-2"/>


</div>






<!-- Email -->


<div>


<x-input-label for="email" value="Email"/>


<x-text-input

id="email"

name="email"

type="email"

class="mt-1 block w-full"

value="{{old('email')}}"

/>


<x-input-error :messages="$errors->get('email')" class="mt-2"/>


</div>





<!-- Password -->

<div>


<x-input-label value="Password (auto-generated)"/>



<div class="flex items-center space-x-2 mt-1">


<input
id="passwordDisplay"
type="text"
readonly
x-model="createPasswordDisplay"
class="block w-full px-3 py-2 border bg-gray-100 text-gray-700 cursor-not-allowed"
/>


<button
type="button"
x-on:click="copyCreatePassword($event)"
class="btn btn-secondary"
>

<i data-lucide="copy" class="w-5 h-5"></i>

</button>



</div>


<p class="text-gray-500 text-xs mt-1">

Default password format:

<code>[username]1234</code>

</p>



</div>





<input
type="hidden"
name="password"
x-model="createPassword"
/>







<div class="flex justify-end">


<button

type="submit"

class="btn btn-primary"

>

Create CSA

</button>


</div>




</form>


</div>


</x-modal>

<!-- ======================================================
     EDIT CSA MODAL
====================================================== -->


<x-modal name="edit-csa" size="md" title="Edit Meter Reader (CSA)">

<div class="p-6">





<form

x-ref="editForm"

method="POST"

x-bind:action="editFormAction"

x-on:submit.prevent="submitEditForm()"

class="space-y-4"

>


@csrf

@method('PUT')





<!-- Name -->

<div>


<x-input-label for="edit_name" value="Name"/>


<x-text-input

id="edit_name"

name="name"

type="text"

class="mt-1 block w-full"

x-model="editName"

required

/>


<x-input-error :messages="$errors->get('name')" class="mt-2"/>


</div>








<!-- Username -->

<div>


<x-input-label for="edit_username" value="Username"/>



<x-text-input

id="edit_username"

name="username"

type="text"

class="mt-1 block w-full"

x-model="editUsername"

x-on:input="generateEditPassword()"

required

/>



<x-input-error :messages="$errors->get('username')" class="mt-2"/>


</div>







<!-- Email -->


<div>


<x-input-label for="edit_email" value="Email"/>



<x-text-input

id="edit_email"

name="email"

type="email"

class="mt-1 block w-full"

x-model="editEmail"

/>


<x-input-error :messages="$errors->get('email')" class="mt-2"/>


</div>







<!-- Status -->


<div>


<x-input-label for="edit_status" value="Status"/>


<select

id="edit_status"

name="status"

x-model="editStatus"

required

class="mt-1 block w-full border-gray-300 shadow-sm focus:ring-primary focus:border-primary"


>


<option value="ACTIVE">
Active
</option>


<option value="SUSPENDED">
Suspended
</option>


<option value="INACTIVE">
Inactive
</option>


</select>



<x-input-error :messages="$errors->get('status')" class="mt-2"/>


</div>








<!-- Password -->


<div>


<x-input-label value="Password (auto-generated)"/>



<div class="flex items-center space-x-2 mt-1">


<input

type="text"

readonly

x-model="editPasswordDisplay"

class="block w-full px-3 py-2 border bg-gray-100 text-gray-700 cursor-not-allowed"

/>



<button

type="button"

x-on:click="copyEditPassword($event)"

class="btn btn-secondary"

>

<i data-lucide="copy" class="w-5 h-5"></i>

</button>


</div>



<p class="text-gray-500 text-xs mt-1">

Updates automatically when username changes.

</p>



</div>







<input

type="hidden"

name="password"

x-model="editPassword"

/>









<div class="flex justify-end">


<button

type="submit"

class="btn btn-primary"

>


Save Changes


</button>


</div>





</form>



</div>


</x-modal>





@push('scripts')

<script>


document.addEventListener('alpine:init',()=>{


Alpine.data('csaForm',()=>({


/*
|--------------------------------------------------------------------------
| Create CSA State
|--------------------------------------------------------------------------
*/

createUsername:'',

createPassword:'',

createPasswordDisplay:'',
/*
|--------------------------------------------------------------------------
| Edit CSA State
|--------------------------------------------------------------------------
*/


selectedCsa:null,


editName:'',

editUsername:'',

editEmail:'',

editStatus:'ACTIVE',


editPassword:'',

editPasswordDisplay:'',






/*
|--------------------------------------------------------------------------
| Laravel route placeholder
|--------------------------------------------------------------------------
*/


actionTemplate:
"{{ route('readings.csas.update',['csa'=>'CSA_ID']) }}",






/*
|--------------------------------------------------------------------------
| Populate Edit Modal
|--------------------------------------------------------------------------
*/


selectCsa(csa)
{


this.selectedCsa = csa;



this.editName = csa.name ?? '';

this.editUsername = csa.username ?? '';

this.editEmail = csa.email ?? '';

this.editStatus = csa.status ?? 'ACTIVE';



this.generateEditPassword();



},








/*
|--------------------------------------------------------------------------
| Password generator
|--------------------------------------------------------------------------
*/
generateCreatePassword()
{

    let username = (this.createUsername || '').trim();


    this.createPassword =
        username
        ? username + '1234'
        : '';


    this.createPasswordDisplay =
        this.createPassword;

},

copyCreatePassword(event)
{

    if(!this.createPasswordDisplay)
    {
        return;
    }


    navigator.clipboard.writeText(
        this.createPasswordDisplay
    );


    const button = event.currentTarget;

    const original = button.innerHTML;


    button.textContent='Copied!';


    setTimeout(()=>{

        button.innerHTML = original;

    },2000);

},

generateEditPassword()
{


let username = (this.editUsername || '').trim();



this.editPassword =
username
? username + '1234'
: '';



this.editPasswordDisplay =
this.editPassword;



},







/*
|--------------------------------------------------------------------------
| Dynamic PUT route
|--------------------------------------------------------------------------
*/


get editFormAction()
{


if(!this.selectedCsa)
{

return '#';

}



return this.actionTemplate.replace(

'CSA_ID',

this.selectedCsa.id

);



},








/*
|--------------------------------------------------------------------------
| Submit
|--------------------------------------------------------------------------
*/


submitEditForm()
{


if(!this.selectedCsa)
{

return;

}



this.$refs.editForm.submit();



},







/*
|--------------------------------------------------------------------------
| Copy Password
|--------------------------------------------------------------------------
*/


copyEditPassword(event)
{


if(!this.editPasswordDisplay)
{

return;

}



navigator.clipboard.writeText(
this.editPasswordDisplay
);



const button = event.currentTarget;


const original = button.innerHTML;



button.textContent='Copied!';



setTimeout(()=>{


button.innerHTML=original;


},2000);



}



}));



});

</script>

@endpush


</div>


</x-app-layout>