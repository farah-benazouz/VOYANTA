/* stimulusFetch: 'lazy' */
import { Controller } from '@hotwired/stimulus';
import { Chart, registerables } from 'chart.js';

Chart.register(...registerables);

/*
 * Graphique Chart.js du tableau de bord.
 * Utilisation : <canvas data-controller="graphique"
 *                       data-graphique-type-value="bar"
 *                       data-graphique-libelles-value='["janv.", ...]'
 *                       data-graphique-valeurs-value='[3, ...]'
 *                       data-graphique-titre-value="Réservations"></canvas>
 * Les données sont aussi présentes dans un tableau accessible placé à côté du graphique.
 */
export default class extends Controller {
    static values = {
        type: { type: String, default: 'bar' },
        libelles: Array,
        valeurs: Array,
        titre: String,
        couleurs: Array,
    };

    connect() {
        // Palette Voyanta : vert forêt par défaut, séparateurs ivoire, texte anthracite.
        const foret = '#123B35';
        const couleurs = this.couleursValue.length > 0 ? this.couleursValue : [foret];
        const circulaire = this.typeValue === 'doughnut' || this.typeValue === 'pie';
        const mouvementReduit = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        Chart.defaults.color = '#263238';
        Chart.defaults.borderColor = '#DDD4C3';

        this.graphique = new Chart(this.element, {
            type: this.typeValue,
            data: {
                labels: this.libellesValue,
                datasets: [{
                    label: this.titreValue,
                    data: this.valeursValue,
                    backgroundColor: circulaire ? couleurs : couleurs[0],
                    borderColor: circulaire ? '#F5F1E9' : couleurs[0],
                    borderWidth: circulaire ? 2 : 0,
                    borderRadius: circulaire ? 0 : 4,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: mouvementReduit ? false : { duration: 600 },
                plugins: { legend: { display: circulaire, position: 'bottom' } },
                scales: circulaire ? {} : {
                    y: { beginAtZero: true, ticks: { precision: 0 } },
                    x: { grid: { display: false } },
                },
            },
        });
    }

    disconnect() {
        this.graphique?.destroy();
    }
}
