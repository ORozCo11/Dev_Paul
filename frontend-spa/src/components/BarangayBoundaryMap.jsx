import { useEffect, useMemo, useState } from 'react';
import { MapContainer, Polygon, TileLayer } from 'react-leaflet';
import api from '../api/axios';
import { geoJsonToPolygons } from '../utils/boundary';

// The barangay's outline on a map.
export default function BarangayBoundaryMap({ barangay, children }) {
  const [loaded, setLoaded] = useState(null);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    let current = true;
    api.get(`/barangays/${barangay.id}`)
      .then(({ data }) => { if (current) setLoaded(data); })
      .catch(() => { if (current) setFailed(true); });
    return () => { current = false; };
    // Reload after a candidate is saved, confirmed or discarded.
  }, [barangay.id, barangay.pending_boundary, barangay.boundary_status]);

  const geometry = barangay.pending_boundary ?? loaded?.boundary;
  const polygons = useMemo(() => geoJsonToPolygons(geometry), [geometry]);

  return (
    <section className="sa-barangay-map">
      <h3>Barangay boundary</h3>
      {polygons.length > 0 ? (
        <MapContainer key={JSON.stringify(geometry)} className="sa-barangay-map-canvas" bounds={polygons.flat(2)} scrollWheelZoom={false}>
          <TileLayer attribution="&copy; OpenStreetMap contributors" url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png" />
          {polygons.map((polygon, index) => (
            <Polygon key={index} positions={polygon} pathOptions={{ color: '#2563eb', fillOpacity: 0.15 }} />
          ))}
        </MapContainer>
      ) : (
        <p className="sa-barangay-map-empty" role="status">
          {failed ? 'The map outline could not be loaded.' : loaded ? 'No outline is available for this barangay yet.' : 'Loading the map…'}
        </p>
      )}
      {children}
    </section>
  );
}
