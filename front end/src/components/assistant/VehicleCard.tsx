import { useState } from 'react';
import { ArrowUpRight, CalendarDays, CarFront, Cog, Fuel, Gauge, Layers, Settings2 } from 'lucide-react';
import { Link } from 'react-router-dom';
import { formatExactPrice, type Vehicle } from './api';

export default function VehicleCard({ car, onView, reasons }: { car: Vehicle; onView: () => void; reasons?: string[] }) {
  const [broken, setBroken] = useState<string[]>([]);
  const image = [car.coverUrl, ...car.galleryUrls].find(url => url && !broken.includes(url));
  const title = car.title || [car.make, car.model, car.variant].filter(Boolean).join(' ');
  const specs = [
    { label: 'Year', value: car.year, Icon: CalendarDays },
    { label: 'Mileage', value: car.mileage == null ? null : `${car.mileage.toLocaleString('en-LK')} km`, Icon: Gauge },
    { label: 'Fuel', value: car.fuel_type, Icon: Fuel },
    { label: 'Transmission', value: car.transmission, Icon: Cog },
    { label: 'Engine', value: car.engine_cc == null ? null : `${car.engine_cc} cc`, Icon: Settings2 },
    { label: 'Variant', value: car.variant, Icon: Layers },
  ];
  return (
    <article className="chat-car">
      <div className="chat-car-overview">
        <div className="chat-car-media">
          {image
            ? <img key={image} src={image} alt={title} loading="lazy" onError={() => setBroken(previous => [...previous, image])} />
            : <span><CarFront size={21} aria-hidden="true" />Image unavailable</span>}
        </div>
        <div>
          <h3>{title}</h3>
          <p className="chat-car-price">{formatExactPrice(car.price)}</p>
          <span className="chat-available"><i aria-hidden="true" />Available</span>
        </div>
      </div>
      <dl className="chat-car-specs">
        {specs.filter(({ value }) => value != null && value !== '').map(({ label, value, Icon }) => (
          <div key={label}><dt><Icon size={13} aria-hidden="true" />{label}</dt><dd>{value}</dd></div>
        ))}
      </dl>
      {reasons?.length ? <ul className="chat-car-reasons">{reasons.map(reason => <li key={reason}>{reason}</li>)}</ul> : null}
      <Link to={`/#vehicle-${car.id}`} onClick={onView} className="chat-car-link" aria-label={`View Vehicle: ${title}`}>
        View Vehicle <ArrowUpRight size={15} aria-hidden="true" />
      </Link>
    </article>
  );
}
