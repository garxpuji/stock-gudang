<details class="border-t border-slate-100 pt-3" @if($errors->has('reason')) open @endif>
    <summary class="text-sm font-semibold text-rose-700 py-1">{{ $label }}</summary>
    <form action="{{ route('stock-requests.'.$action, $stockRequest) }}" method="POST" class="mt-2 space-y-2">
        @csrf
        <label class="block">Alasan
            <textarea class="request-input mt-1" name="reason" maxlength="500" rows="3" required>{{ old('reason') }}</textarea>
        </label>
        <button class="request-danger w-full">{{ $label }}</button>
    </form>
</details>
