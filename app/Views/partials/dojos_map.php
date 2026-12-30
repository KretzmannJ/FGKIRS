<?php
/** Interactive RS/SC map. Expects $dojoData and the page's openModal(id). */
$mapDojos = [];
foreach ($dojoData as $id => $d) {
    if ($d['position']) {
        $mapDojos[] = ['id' => $id, 'name' => $d['name'], 'city' => $d['city'], 'logo' => $d['logo'], 'position' => $d['position']];
    }
}
?>
<link rel="stylesheet" href="/assets/js/lib/leaflet/leaflet.css">
<link rel="stylesheet" href="/assets/js/lib/leaflet/MarkerCluster.css">
<style>
    #dojoMap { isolation: isolate; height: clamp(420px, 70vh, 640px); background: radial-gradient(circle at 45% 55%, #1e293b 0%, #0b1120 75%); }
    .dojo-pin { width: 46px; height: 46px; border-radius: 50%; background: #fff; border: 3px solid #facc15; box-shadow: 0 6px 16px rgba(0,0,0,.55); display: flex; align-items: center; justify-content: center; overflow: hidden; transition: transform .15s; font-weight: 900; color: #0f172a; }
    .dojo-pin img { width: 100%; height: 100%; object-fit: contain; }
    .leaflet-marker-icon:hover .dojo-pin, .leaflet-marker-icon:focus .dojo-pin { transform: scale(1.18); }
    .dojo-cluster { background: #dc2626; border-color: #fff; color: #fff; font-size: 16px; }
    .dojo-tip { border: 0; border-radius: 14px; padding: 10px 12px; box-shadow: 0 12px 30px rgba(0,0,0,.35); }
    .dojo-tip-row { display: flex; align-items: center; gap: 10px; padding: 3px 0; }
    .dojo-tip-row img { max-width: none; flex-shrink: 0; width: 44px; height: 44px; object-fit: contain; }
    .dojo-tip-row b { display: block; color: #0f172a; font-size: 13px; }
    .dojo-tip-row span { color: #64748b; font-size: 11px; }
    .map-label { background: none; border: 0; box-shadow: none; color: #64748b; font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; }
    .map-label::before { display: none; }
    #dojoMap .leaflet-control-attribution { background: transparent; color: #475569; }
    #dojoMap .leaflet-control-attribution a { color: #64748b; }
</style>

<div id="dojoMap" class="rounded-3xl overflow-hidden shadow-xl mb-10" role="region" aria-label="Mapa dos dojos filiados"></div>

<script src="/assets/js/lib/leaflet/leaflet.js"></script>
<script src="/assets/js/lib/leaflet/leaflet.markercluster.js"></script>
<script>
(function () {
    document.getElementById('dojoMapSlot').appendChild(document.getElementById('dojoMap'));
    const dojos = <?= json_encode($mapDojos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const fallback = '/assets/images/default-post.jpg';

    const map = L.map('dojoMap', { scrollWheelZoom: false, zoomSnap: 0.25, minZoom: 5, maxZoom: 13 });
    map.attributionControl.setPrefix(false).addAttribution('Malha: IBGE');
    const bounds = L.latLngBounds([[-33.75, -57.65], [-26.0, -48.35]]);
    map.fitBounds(bounds, { padding: [10, 10] });
    map.setMaxBounds(bounds.pad(0.35));

    const styles = {
        rs: { color: '#facc15', weight: 2, fillColor: '#334155', fillOpacity: .75 },
        sc: { color: '#94a3b8', weight: 1.5, fillColor: '#1e293b', fillOpacity: .75 },
    };
    // SC first so the RS border is always drawn on top
    Promise.all(['sc', 'rs'].map(uf => fetch(`/assets/geo/${uf}.json`).then(r => r.json()).then(geo => [uf, geo])))
        .then(layers => layers.forEach(([uf, geo]) => L.geoJSON(geo, { style: styles[uf], interactive: false }).addTo(map)));

    // City names sit under the pins
    map.createPane('cityLabels').style.zIndex = 450;
    [['Porto Alegre', -30.03, -51.23], ['Santa Maria', -29.69, -53.81], ['Pelotas', -31.77, -52.34],
     ['Passo Fundo', -28.26, -52.41], ['Florianópolis', -27.59, -48.55], ['Chapecó', -27.10, -52.62]]
        .forEach(([name, lat, lng]) => L.tooltip({ permanent: true, direction: 'center', className: 'map-label', pane: 'cityLabels' })
            .setLatLng([lat, lng]).setContent(name).addTo(map));

    const tip = d => `<div class="dojo-tip-row"><img src="${esc(d.logo || fallback)}" alt="">
        <div><b>${esc(d.name.trim())}</b><span>${esc(d.city)}</span></div></div>`;
    const tipOptions = { direction: 'top', offset: [0, -24], className: 'dojo-tip', opacity: 1 };

    const cluster = L.markerClusterGroup({
        maxClusterRadius: 48,
        showCoverageOnHover: false,
        spiderfyDistanceMultiplier: 2,
        iconCreateFunction: c => L.divIcon({ className: '', iconSize: [46, 46], html: `<div class="dojo-pin dojo-cluster">${c.getChildCount()}</div>` }),
    });

    const markers = dojos.map(d => {
        const marker = L.marker(d.position, {
            title: '', alt: d.name, keyboard: true,
            icon: L.divIcon({ className: '', iconSize: [46, 46], html: `<div class="dojo-pin"><img src="${esc(d.logo || fallback)}" alt="${esc(d.name)}"></div>` }),
        }).bindTooltip(tip(d), tipOptions).on('click keypress', () => openModal(d.id));
        marker.search = `${d.name} ${d.city}`.toLowerCase();
        return marker;
    });
    cluster.addLayers(markers);
    cluster.on('clustermouseover', e => e.layer.bindTooltip(
        e.layer.getAllChildMarkers().slice(0, 6).map(m => m.getTooltip().getContent()).join(''), tipOptions).openTooltip());
    cluster.on('clustermouseout clusterclick', e => e.layer.unbindTooltip());
    map.addLayer(cluster);

    document.getElementById('dojoSearch')?.addEventListener('input', function () {
        const term = this.value.toLowerCase().trim();
        cluster.clearLayers();
        cluster.addLayers(markers.filter(m => m.search.includes(term)));
    });
})();
</script>
