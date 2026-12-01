@if($ticket->isCancelled())
    <div class="px-4 sm:px-6 py-4 border-t border-gray-100 bg-gray-50/60 flex items-center gap-2.5">
        <svg class="w-4 h-4 text-gray-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" /></svg>
        <p class="text-sm text-gray-500">This ticket was cancelled, so commenting is disabled. Submit a new ticket if you still need help.</p>
    </div>
@elseif($ticket->isClosed())
    <div class="px-4 sm:px-6 py-4 border-t border-gray-100 bg-gray-50/60 flex items-center gap-2.5">
        <svg class="w-4 h-4 text-gray-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" /></svg>
        <p class="text-sm text-gray-500">This ticket is closed, so commenting is disabled. Submit a new ticket if you need further help.</p>
    </div>
@elseif((auth()->user()->isItSupport() || auth()->user()->isAdmin()) && !$ticket->assigned_to)
    <div class="px-4 sm:px-6 py-4 border-t border-gray-100 bg-amber-50/60 flex items-center gap-2.5">
        <svg class="w-4 h-4 text-amber-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" /></svg>
        <p class="text-sm text-amber-800">This ticket isn't assigned yet — accept it above before commenting.</p>
    </div>
@else
    <form @submit.prevent="send" class="cm-composer px-4 sm:px-6 py-4 border-t border-gray-100 bg-gray-50/40"
          :class="dragging && 'cm-composer--drag'"
          @dragover.prevent="dragging = true" @dragleave.prevent="dragging = false" @drop.prevent="onDrop($event)">

        {{-- IT only: staff often forget the screenshot, so asking for one is a single tap --}}
        @unless(auth()->user()->isStaff())
            <button type="button" class="cm-quick" x-show="draft.trim() === '' && files.length === 0" @click="askForScreenshot()">
                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3.75 21h16.5a1.5 1.5 0 001.5-1.5V4.5a1.5 1.5 0 00-1.5-1.5H3.75a1.5 1.5 0 00-1.5 1.5v15a1.5 1.5 0 001.5 1.5zm10.5-11.25h.008v.008h-.008V9.75zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z" /></svg>
                Ask for a screenshot
            </button>
        @endunless

        {{-- Pictures waiting to be sent --}}
        <div class="cm-att-strip" x-show="files.length" x-cloak>
            <template x-for="f in files" :key="f.id">
                <div class="cm-att">
                    <img :src="f.url" :alt="f.name">
                    <button type="button" class="cm-att__x" @click="removeFile(f.id)" :aria-label="'Remove ' + f.name">&times;</button>
                </div>
            </template>
            <span class="cm-att-count" x-text="files.length + (files.length === 1 ? ' image' : ' images') + ' ready to send'"></span>
        </div>
        <p class="cm-att-error" x-show="error" x-cloak x-text="error" role="alert"></p>

        <div class="flex gap-3">
            <div class="hidden sm:block shrink-0"><x-avatar :user="auth()->user()" size="md" /></div>
            <div class="flex-1">
                <textarea
                    x-ref="input"
                    x-model="draft"
                    {{-- Enter posts on a computer; on a phone keyboard Enter is a new line and the round button posts --}}
                    @keydown.enter="if (!$event.shiftKey && !$event.isComposing && !window.matchMedia('(pointer: coarse)').matches) { $event.preventDefault(); send() }"
                    {{-- Ctrl+V with a screenshot on the clipboard attaches it --}}
                    @paste="onPaste($event)"
                    @input="autosize($event.target)"
                    rows="1"
                    class="block w-full rounded-lg border-gray-300 text-sm focus:border-green-700 focus:ring-green-700 resize-none bg-white"
                    placeholder="Write a comment..."
                    :disabled="sending"
                ></textarea>
                <div class="flex items-center gap-3 mt-2">
                    <button type="button" class="cm-attach" @click="$refs.file.click()" :disabled="sending || files.length >= 4" title="Attach an image" aria-label="Attach an image">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M18.375 12.739l-7.693 7.693a4.5 4.5 0 01-6.364-6.364l10.94-10.94A3 3 0 1119.5 7.372L8.552 18.32m.009-.01l-.01.01m5.699-9.941l-7.81 7.81a1.5 1.5 0 002.112 2.13" /></svg>
                        <span>Attach image</span>
                    </button>
                    <input type="file" x-ref="file" class="hidden" accept="image/jpeg,image/png,image/gif,image/webp" multiple @change="pickFiles($event)">
                    <p class="flex-1 text-xs text-gray-400 hidden sm:block"><kbd class="px-1.5 py-0.5 rounded border border-gray-200 bg-white font-sans">Enter</kbd> to post, <kbd class="px-1.5 py-0.5 rounded border border-gray-200 bg-white font-sans">Shift+Enter</kbd> new line, <kbd class="px-1.5 py-0.5 rounded border border-gray-200 bg-white font-sans">Ctrl+V</kbd> pastes a screenshot</p>
                    <button type="submit" aria-label="Post comment"
                        {{-- keep focus in the box: otherwise the keyboard closes, the layout jumps, and the tap misses the button --}}
                        @mousedown.prevent
                        class="btn btn-primary ml-auto"
                        :disabled="!canSend">
                        <span x-show="!sending">Post Comment</span>
                        <span x-show="sending">Posting…</span>
                        {{-- phones: a round "send" button with just this icon (the words are hidden) --}}
                        <svg class="cm-send-ico" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 12L3.269 3.126A59.768 59.768 0 0121.485 12 59.77 59.77 0 013.27 20.876L5.999 12zm0 0h7.5"/></svg>
                    </button>
                </div>
            </div>
        </div>
    </form>
@endif
