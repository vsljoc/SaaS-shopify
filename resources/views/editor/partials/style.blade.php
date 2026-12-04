{{-- Style tab of the selected section (design/notes/STYLE.md §1; design: design/pages/editor--style*.html).
     Groups open and close; each group's summary says what is set. The header global gets background
     colour, text and type only. Changes restyle the preview at once (editor-frame.js, message "style"). --}}
<div class="ed-style">
    <template x-if="styleStrays().length">
        <div class="alert alert--bad" role="alert" style="margin-bottom:12px"><svg class="icon" aria-hidden="true"><use href="#i-alert"/></svg><div><template x-for="(m, mi) in styleStrays()" :key="mi"><p x-text="m"></p></template></div></div>
    </template>
    <template x-for="g in styleGroups()" :key="g.key">
        <section class="ed-sg" :aria-labelledby="'sg-' + g.key + '-h'">
            <h3 class="ed-sg__h" :id="'sg-' + g.key + '-h'">
                <button class="ed-sg__toggle" type="button" :aria-expanded="sgOpen[g.key] ? 'true' : 'false'" :aria-controls="'sg-' + g.key" x-on:click="sgOpen[g.key] = !sgOpen[g.key]">
                    <span class="ed-sg__name" x-text="g.name"></span>
                    <span class="ed-sg__sum" :class="{ 'is-set': g.set || g.bad, 'is-bad': g.bad }" x-text="g.sum"></span>
                </button>
            </h3>
            <div class="ed-sg__body" :id="'sg-' + g.key" x-show="sgOpen[g.key]">
                <template x-if="sgOpen[g.key]">
                    <div class="ed-sg__fields">
                        <template x-for="c in g.rows" :key="c.id">
                            @include('editor.partials.style-control')
                        </template>
                    </div>
                </template>
            </div>
        </section>
    </template>
    <div class="ed-style__foot">
        <button class="btn btn--secondary" type="button" x-on:click="resetStyle()" :disabled="!hasStyle(current)"><svg class="icon" aria-hidden="true"><use href="#i-undo"/></svg>Reset style</button>
        <p class="hint">Back to the template’s look. Undo brings your style back.</p>
    </div>
</div>
