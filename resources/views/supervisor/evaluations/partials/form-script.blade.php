{{-- resources/views/supervisor/evaluations/partials/form-script.blade.php
     Alpine component for scoring a supervisor evaluation against any form version.
     Usage: x-data="evaluationForm(@js($formLayout), @js($initialScores))"
       formLayout   = { totalPoints, scaled, areas: [{ id, criteria: [ids] }] }
       initialScores = { criterionId: score } --}}

<script>
    function evaluationForm(layout, initialScores) {
        return {
            layout,
            scores: {},
            showIncompleteWarning: false,

            init() {
                const s = {};
                this.layout.areas.forEach(a => a.criteria.forEach(id => {
                    const v = initialScores ? initialScores[id] : undefined;
                    s[id] = (v === null || v === undefined) ? '' : v;
                }));
                this.scores = s;
            },

            round(n) { return Math.round(n * 100) / 100; },

            areaTotal(areaId) {
                const area = this.layout.areas.find(a => a.id === areaId);
                if (! area) return 0;
                return this.round(area.criteria.reduce((t, id) => t + (Number(this.scores[id]) || 0), 0));
            },

            rawTotal() {
                return this.round(this.layout.areas.reduce((t, a) => t + this.areaTotal(a.id), 0));
            },

            // Out of 100 (scaled when the form's points do not add up to 100).
            grandTotal() {
                const raw = this.rawTotal();
                if (! this.layout.scaled || ! this.layout.totalPoints) return raw;
                return this.round(raw / this.layout.totalPoints * 100);
            },

            incompleteCriteria() {
                const missing = [];
                this.layout.areas.forEach(a => a.criteria.forEach(id => {
                    const v = this.scores[id];
                    if (v === '' || v === null || v === undefined || Number.isNaN(Number(v))) missing.push(id);
                }));
                return missing;
            },

            descriptiveEquivalent() {
                const t = this.grandTotal();
                if (t >= 96) return 'Excellent';
                if (t >= 90) return 'Very Satisfactory';
                if (t >= 82) return 'Satisfactory';
                if (t >= 75) return 'Needs Improvement';
                return 'Poor';
            },

            descriptiveClass() {
                const t = this.grandTotal();
                if (t >= 96) return 'bg-emerald-50 text-emerald-700';
                if (t >= 90) return 'bg-blue-50 text-blue-700';
                if (t >= 82) return 'bg-indigo-50 text-indigo-700';
                if (t >= 75) return 'bg-amber-50 text-amber-700';
                return 'bg-rose-50 text-rose-700';
            },

            onSubmit(e) {
                if (this.incompleteCriteria().length > 0) {
                    e.preventDefault();
                    this.showIncompleteWarning = true;
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                } else {
                    this.showIncompleteWarning = false;
                }
            }
        }
    }
</script>
