import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['card', 'preview', 'title', 'search', 'empty'];
    connect() { this.category = ''; }
    show(event) {
        const button = event.currentTarget;
        this.previewTarget.src = button.dataset.url;
        this.titleTarget.textContent = button.dataset.title;
        this.cardTargets.forEach(card => card.classList.toggle('selected', card.contains(button)));
    }
    filter(event) {
        if (event.currentTarget.dataset.category !== undefined) this.category = event.currentTarget.dataset.category;
        const query = this.hasSearchTarget ? this.searchTarget.value.trim().toLocaleLowerCase('fr') : '';
        let count = 0;
        this.cardTargets.forEach(card => {
            const match = (!this.category || card.dataset.category === this.category) && (!query || card.dataset.title.toLocaleLowerCase('fr').includes(query));
            card.hidden = !match;
            if (match) count++;
        });
        if (this.hasEmptyTarget) this.emptyTarget.hidden = count !== 0;
    }
}
