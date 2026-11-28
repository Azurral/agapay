@props(['name', 'title', 'action', 'document', 'button', 'signer'])
{{-- Signing an acknowledgment receipt (panel, Dec 4): the AR itself on the left, so the office sees what it signs; on
     the right the office draws its signature (mouse, pen or finger) or attaches a picture of it, then signs. The
     signature is printed on the AR above the office's line with the name and time. Nothing is saved for next time. --}}
<x-ui.modal :name="$name" :title="$title" width="wide" top="90">
    <form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="grid grid-cols-[1fr_420px] gap-[18px]"
          x-data="{
              mode: 'draw', drawn: false, file: null, preview: null, drawing: false,
              get ready() { return this.mode === 'draw' ? this.drawn : this.file !== null },
              pad() { return this.$refs.pad },
              start(e) { const c = this.pad(), r = c.getBoundingClientRect(), g = c.getContext('2d');
                  this.drawing = true; g.lineWidth = 2.4; g.lineCap = 'round'; g.lineJoin = 'round'; g.strokeStyle = '#0b1f5c';
                  g.beginPath(); g.moveTo((e.clientX - r.left) * c.width / r.width, (e.clientY - r.top) * c.height / r.height); c.setPointerCapture(e.pointerId); },
              move(e) { if (! this.drawing) return; const c = this.pad(), r = c.getBoundingClientRect(), g = c.getContext('2d');
                  g.lineTo((e.clientX - r.left) * c.width / r.width, (e.clientY - r.top) * c.height / r.height); g.stroke(); this.drawn = true; },
              end() { this.drawing = false; if (this.drawn) this.$refs.data.value = this.pad().toDataURL('image/png'); },
              clear() { const c = this.pad(); c.getContext('2d').clearRect(0, 0, c.width, c.height); this.drawn = false; this.$refs.data.value = ''; },
              pick(e) { this.file = e.target.files[0] ?? null; this.preview = this.file ? URL.createObjectURL(this.file) : null; }
          }">
        @csrf
        <iframe src="{{ $document }}#toolbar=0&view=FitH" title="The acknowledgment receipt to sign" loading="lazy"
                class="h-[560px] w-full rounded-[12px] border border-black/15 bg-white"></iframe>

        <div class="flex flex-col gap-[12px] text-[13px]">
            <p>You are signing as <b>{{ $signer }}</b>. Check the receipt on the left, then sign below.</p>
            <div class="flex gap-[8px] text-[13px] font-bold" role="tablist">
                <button type="button" role="tab" @click="mode = 'draw'" :aria-selected="mode === 'draw'"
                        :class="mode === 'draw' ? 'bg-brand text-white' : 'border-[1.5px] border-brand-soft'" class="rounded-[50px] px-[16px] py-[6px]">Draw signature</button>
                <button type="button" role="tab" @click="mode = 'attach'" :aria-selected="mode === 'attach'"
                        :class="mode === 'attach' ? 'bg-brand text-white' : 'border-[1.5px] border-brand-soft'" class="rounded-[50px] px-[16px] py-[6px]">Attach signature</button>
            </div>

            <div x-show="mode === 'draw'">
                <canvas x-ref="pad" width="760" height="300" aria-label="Signature pad: draw your signature here"
                        @pointerdown.prevent="start($event)" @pointermove.prevent="move($event)" @pointerup="end()" @pointerleave="end()"
                        class="h-[170px] w-full cursor-crosshair touch-none rounded-[12px] border-[1.5px] border-dashed border-brand-soft bg-white"></canvas>
                <div class="mt-[4px] flex justify-between text-[12px] text-muted">
                    <span>Sign inside the box with the mouse, a pen or your finger.</span>
                    <button type="button" @click="clear()" class="font-bold text-brand hover:underline">Clear</button>
                </div>
                <input type="hidden" name="signature_data" x-ref="data" :disabled="mode !== 'draw'">
            </div>

            <div x-show="mode === 'attach'" x-cloak>
                <input type="file" name="signature_file" accept="image/png,image/jpeg" @change="pick($event)" :disabled="mode !== 'attach'"
                       class="w-full text-[12px] file:mr-[8px] file:rounded-full file:border-0 file:bg-tint file:px-[12px] file:py-[5px] file:font-bold">
                <p class="mt-[4px] text-[12px] text-muted">A photo or scan of your signature on white paper (PNG or JPG).</p>
                <img x-show="preview" :src="preview" alt="Signature to attach" class="mt-[8px] max-h-[150px] rounded-[10px] border border-black/10 bg-white object-contain">
            </div>

            <button type="submit" :disabled="! ready" class="bg-brand-button gradient-button mt-auto h-[42px] rounded-[50px] text-[14px] font-bold text-white disabled:cursor-not-allowed disabled:opacity-50">{{ $button }}</button>
        </div>
    </form>
</x-ui.modal>
