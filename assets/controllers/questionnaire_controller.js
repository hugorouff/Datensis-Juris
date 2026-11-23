import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['form', 'status', 'preview', 'previewOpen', 'step', 'stepButton', 'position', 'finalAction', 'ecart', 'progress', 'progressBar', 'documentSelect', 'previewStatus', 'affectation', 'affectationMessage'];
    static values = { saveUrl: String, pdfUrl: String, initialStep: Number, listUrl: String };

    connect() {
        this.visited = new Set((this.formTarget.querySelector('[name="etapes_vues"]')?.value || '').split(',').filter(Boolean).map(Number));
        this.currentStep = Math.max(0, Math.min(this.stepTargets.length - 1, this.initialStepValue || 0));
        if (this.stepTargets.length) {
            this.formTarget.noValidate = true;
            this.showStep();
        }
        this.syncConditions();
        this.revision = 0;
        this.savedRevision = 0;
        this.saving = false;
        this.timer = null;
        this.refreshDocuments();
        this.onExit = (event) => {
            if (this.revision !== this.savedRevision) { event.preventDefault(); event.returnValue = ''; }
        };
        window.addEventListener('beforeunload', this.onExit);
        this.element.querySelectorAll('[data-prototype]').forEach((container) => {
            let index = Math.max(-1, ...Array.from(container.querySelectorAll('[name]')).map(el => {
                const match = el.name.match(/\[(\d+)\]/); return match ? Number(match[1]) : -1;
            })) + 1;
            const shell = container.closest('.collection-shell');
            const refresh = () => {
                const rows = [...container.children];
                rows.forEach((row, i) => { const n = row.querySelector('.record-index'); if (n) n.textContent = String(i + 1).padStart(2, '0'); });
                const empty = shell?.querySelector('.collection-empty');
                if (empty) empty.hidden = rows.length > 0;
            };
            const arm = (row) => {
                const button = document.createElement('button');
                button.type = 'button'; button.className = 'btn btn-sm btn-ghost-danger'; button.textContent = 'Retirer';
                button.addEventListener('click', () => { row.remove(); refresh(); this.changed(); });
                (row.querySelector('.collection-remove') || row).append(button);
            };
            Array.from(container.children).forEach(arm);
            const add = document.createElement('button');
            add.type = 'button'; add.className = 'btn btn-sm btn-outline'; add.textContent = '+ Ajouter une ligne';
            add.addEventListener('click', () => {
                const temp = document.createElement(container.tagName === 'TBODY' ? 'tbody' : 'div');
                temp.innerHTML = container.dataset.prototype.replace(/__name__label__/g, '').replace(/__name__/g, index++);
                const row = temp.firstElementChild;
                if (!row) return;
                container.append(row); arm(row); refresh(); this.changed();
                row.querySelector('input, select, textarea')?.focus();
            });
            if (shell) shell.querySelector('.collection-actions').append(add); else container.after(add);
            refresh();
        });
    }
    disconnect() {
        clearTimeout(this.timer);
        window.removeEventListener('beforeunload', this.onExit);
    }
    changed() {
        this.syncConditions();
        if (this.hasAffectationTarget) this.affectationTarget.dataset.valide = '0';
        this.updateRecap();
        this.revision++;
        this.statusTarget.textContent = 'Modifications en attente…';
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.save(), 900);
    }
    async save() {
        if (this.saving || this.savedRevision === this.revision) return;
        this.saving = true;
        const revision = this.revision;
        this.statusTarget.textContent = 'Enregistrement…';
        try {
            const response = await fetch(this.saveUrlValue, {
                method: 'POST', body: new FormData(this.formTarget),
                headers: { 'Accept': 'application/json' }
            });
            if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) throw new Error();
            const result = await response.json();
            if (!result.saved) throw new Error();
            this.savedRevision = revision;
            if (result.analyse && this.hasAffectationTarget) {
                this.affectationTarget.dataset.valide = result.analyse.valide ? '1' : '0';
                for (const [bloc, html] of Object.entries(result.fragmentsAffectation || {})) {
                    this.element.querySelectorAll(`[data-affectation-slot="${bloc}"]`).forEach(slot => { slot.innerHTML = html; });
                }
            }
            if (result.progression && this.hasProgressTarget) {
                this.progressTarget.textContent = `${result.progression.pourcentage} % renseigné`;
                this.progressBarTarget.value = result.progression.pourcentage;
                this.stepButtonTargets.forEach((b, i) => b.classList.toggle('complete', !!result.progression.etapes[i]));
            }
            if (this.hasEcartTarget && result.ecart !== null) {
                const number = new Intl.NumberFormat('fr-FR', {style:'currency', currency:'EUR'}).format(result.ecart);
                this.ecartTarget.textContent = Math.abs(result.ecart) < 0.01 ? 'Projet d’affectation équilibré.' : `Affectation : ${number} restent à répartir (négatif = dépassement).`;
            }
            this.statusTarget.textContent = `Enregistré à ${result.at}`;
            await this.refreshDocuments();
            this.chooseDocument();
        } catch {
            this.statusTarget.textContent = 'Échec de sauvegarde. Vos modifications restent à enregistrer. Cliquez sur Réessayer.';
        } finally {
            this.saving = false;
            if (this.revision > revision) this.save();
        }
    }
    async refreshDocuments() {
        if (!this.hasDocumentSelectTarget || !this.hasListUrlValue) return;
        try {
            const response = await fetch(this.listUrlValue, {headers:{Accept:'application/json'}});
            if (!response.ok) throw new Error();
            const result = await response.json();
            const selection = this.documentSelectTarget.value;
            this.documentSelectTarget.replaceChildren(new Option('Synthèse des informations enregistrées', ''));
            for (const doc of result.documents) {
                this.documentSelectTarget.add(new Option(`${doc.groupe} · ${doc.titre}${doc.modifie ? ' (corrigé manuellement)' : ''}`, doc.cle));
            }
            if ([...this.documentSelectTarget.options].some(o => o.value === selection)) this.documentSelectTarget.value = selection;
            this.previewStatusTarget.textContent = `${result.documents.length} projet(s) consultable(s) depuis les réponses sauvegardées.`;
        } catch {
            this.previewStatusTarget.textContent = 'La liste des projets n’a pas pu être actualisée. Les réponses restent enregistrées.';
        }
    }
    chooseDocument() {
        const params = new URLSearchParams({v:String(Date.now())});
        if (this.hasDocumentSelectTarget && this.documentSelectTarget.value) params.set('document', this.documentSelectTarget.value);
        const url = `${this.pdfUrlValue}?${params}`;
        this.previewTarget.src = `${url}#toolbar=1&navpanes=0&view=FitH`;
        if (this.hasPreviewOpenTarget) this.previewOpenTarget.href = url;
    }
    value(name) { return this.formTarget.elements.namedItem(`form[${name}]`)?.value || ''; }
    hasAmount(names) { return names.some(name => Number(this.value(name).replace(/\s/g,'').replace(',','.')) !== 0 && this.value(name) !== ''); }
    syncConditions() {
        if (!this.hasAffectationTarget) return;
        const conditions = {
            reserve: this.value('dotation_mode') === 'Montant libre' || this.hasAmount(['reserve_legale']),
            distribution: this.value('distribution') === 'Oui' || this.hasAmount(['dividendes','prelevement_report']),
            mouvements: this.value('mouvement_reserves') === 'Oui' || this.hasAmount(['prelevement_reserves','reserves_vers_report','reserves_vers_contractuelles','reserves_vers_reglementees','reserves_vers_legale','reserves_vers_dividendes']),
        };
        this.affectationTarget.querySelectorAll('[data-condition]').forEach(el => { el.hidden = !conditions[el.dataset.condition]; });
    }
    updateRecap() {
        const formatter = new Intl.NumberFormat('fr-FR', {style:'currency', currency:'EUR'});
        this.element.querySelectorAll('[data-questionnaire-money-field]').forEach(cell => {
            const control = this.formTarget.elements.namedItem(`form[${cell.dataset.questionnaireMoneyField}]`);
            const raw = control?.value?.trim();
            const amount = raw ? Number(raw.replace(/\s/g, '').replace(',', '.')) : NaN;
            cell.textContent = Number.isFinite(amount) ? formatter.format(amount) : 'Non renseigné';
        });
    }
    showStep() {
        this.updateRecap();
        this.visited.add(this.currentStep);
        const visited = this.formTarget.querySelector('[name="etapes_vues"]');
        if (visited) visited.value = [...this.visited].join(',');
        this.stepTargets.forEach((step, index) => { step.hidden = index !== this.currentStep; });
        this.stepButtonTargets.forEach((button, index) => {
            button.classList.toggle('active', index === this.currentStep);
            button.setAttribute('aria-current', index === this.currentStep ? 'step' : 'false');
        });
        if (this.hasPositionTarget) this.positionTarget.textContent = `Étape ${this.currentStep + 1} / ${this.stepTargets.length}`;
        if (this.hasFinalActionTarget) this.finalActionTarget.hidden = this.currentStep !== this.stepTargets.length - 1;
        const position = this.formTarget.querySelector('[name="etape"]');
        if (position) position.value = this.currentStep;
    }
    jump(event) { this.go(Number(event.currentTarget.dataset.index)); event.currentTarget.closest('details')?.removeAttribute('open'); }
    async next() {
        if (this.currentStep === 15 && this.hasAffectationTarget) {
            while (this.saving) await new Promise(resolve => setTimeout(resolve, 30));
            this.revision++;
            await this.save();
            if (this.savedRevision !== this.revision || this.affectationTarget.dataset.valide !== '1') {
                this.affectationMessageTarget.textContent = 'Le brouillon peut être conservé, mais les points signalés doivent être corrigés avant de continuer.';
                return;
            }
            this.affectationMessageTarget.textContent = '';
        }
        this.go(this.currentStep + 1);
    }
    previous() { this.go(this.currentStep - 1); }
    go(index) {
        this.currentStep = Math.max(0, Math.min(this.stepTargets.length - 1, index));
        this.showStep();
        this.changed();
    }
    async submit(event) {
        // Attend la sauvegarde déjà en cours pour éviter qu’elle écrase la validation finale.
        event.preventDefault();
        clearTimeout(this.timer);
        const button = this.formTarget.querySelector('[type="submit"]');
        if (button) button.disabled = true;
        while (this.saving) await new Promise(resolve => setTimeout(resolve, 50));
        window.removeEventListener('beforeunload', this.onExit);
        this.formTarget.submit();
    }
}
