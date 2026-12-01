import { ChatError, readReply, type ChatClient, type Vehicle } from './api';

const cars: Vehicle[] = [
  { id: 7, title: 'Demo Toyota Aqua', make: 'Toyota', model: 'Aqua', year: 2021, price: '8750000.00',
    mileage: 38000, fuel_type: 'Hybrid', transmission: 'Automatic', engine_cc: 1500, priceCurrency: 'LKR',
    status: 'available', coverUrl: null, galleryUrls: [] },
  { id: 6102, title: 'Synthetic Nissan Leaf', make: 'Nissan', model: 'Leaf', year: 2020, price: '8200000.00',
    fuel_type: 'Electric', transmission: 'Automatic', priceCurrency: 'LKR',
    status: 'available', coverUrl: null, galleryUrls: [] },
];

const extraCars: Vehicle[] = [
  { id: 6103, title: 'Synthetic Honda Fit', make: 'Honda', model: 'Fit', price: '7200000.00',
    priceCurrency: 'LKR', status: 'available', coverUrl: null, galleryUrls: [] },
  { id: 6104, title: 'Synthetic Suzuki Swift', make: 'Suzuki', model: 'Swift', price: '6800000.00',
    priceCurrency: 'LKR', status: 'available', coverUrl: null, galleryUrls: [] },
  { id: 6105, title: 'Synthetic Mazda Demio', make: 'Mazda', model: 'Demio', price: '7100000.00',
    priceCurrency: 'LKR', status: 'available', coverUrl: null, galleryUrls: [] },
];
export const mockVehicle = (id: number) => [...cars, ...extraCars].find(car => car.id === id);

function delay(ms: number, signal: AbortSignal) {
  return new Promise<void>((resolve, reject) => {
    signal.throwIfAborted();
    const abort = () => {
      clearTimeout(timer);
      reject(signal.reason);
    };
    const timer = setTimeout(() => {
      signal.removeEventListener('abort', abort);
      resolve();
    }, ms);
    signal.addEventListener('abort', abort, { once: true });
  });
}

export function createMockChat(): ChatClient {
  let last: Vehicle[] = [];
  let rateLimited = false;
  return {
    async reset(signal) { await delay(200, signal); last = []; rateLimited = false; },
    async send(message, signal) {
      const key = message.trim().toLowerCase();
      await delay(key === '/slow' ? 3200 : 650, signal);
      if (key === '/network') throw new ChatError('The connection was lost. Check your connection and send a new message when ready.');
      if (key === '/unavailable') throw new ChatError('The assistant is temporarily unavailable.');
      if (key === '/timeout') throw new ChatError('The request took too long. Please try again when ready.');
      if (key === '/rate' && !rateLimited) {
        rateLimited = true;
        throw new ChatError('Too many requests. Please try again shortly.', 3, true);
      }
      if (key === '/malformed') return { reply: readReply({ message: 123 }), expired: false };
      const language = /\p{Script=Sinhala}/u.test(message) ? (/\b(?:car|budget|available)\b/i.test(message) ? 'mixed' : 'si')
        : /\b(?:eka|ekak|monawada|keeyada|mata|thiyenawada)\b/i.test(message) ? 'singlish' : 'en';
      const expired = key === '/expired';
      if (expired) last = [];
      const social = key.replace(/[.!?\s]+$/u, '');
      const greeting = /^(?:hello|hi|hey|good morning|good afternoon|good evening|how are you|ayubowan|ආයුබෝවන්)$/u.test(social);
      const thanks = /^(?:thanks|thank you|many thanks|bohoma sthuthi|ස්තූතියි|බොහොම ස්තූතියි)$/u.test(social);
      const capabilities = /^what can you help(?: me)? with$/.test(social);
      if (greeting || thanks || capabilities) {
        const text = capabilities
          ? 'I can help you find available vehicles within your budget, check listing details, and compare vehicles. What would you like to find?'
          : thanks
            ? language === 'si' ? 'ඔබට ස්තූතියි. තවත් වාහන පිළිබඳ ප්‍රශ්නයක් තිබේ නම් අහන්න.'
              : 'You’re welcome. I’m here if you have another vehicle question.'
            : language === 'si' ? 'D&N Automart වෙත සාදරයෙන් පිළිගනිමු. ඔබ සොයන්නේ මොන වගේ වාහනයක්ද?'
              : 'Hello! Welcome to D&N Automart. How can I help you find your next vehicle?';
        return { reply: readReply({ requestId: '0'.repeat(32), message: text, language, vehicles: [],
          clarificationRequired: false }), expired };
      }
      let vehicles = key === '/many' ? [...cars, ...extraCars]
        : /compare|\/compare/.test(key) ? cars : /cheapest|electric/.test(key) ? [cars[1]]
        : /toyota|aqua|hybrid/.test(key) ? [cars[0]] : /details|mileage|price/.test(key) && last.length ? last : cars;
      let text = {
        en: 'Here are the matching synthetic listings.',
        si: 'ඔබේ අවශ්‍යතාවලට ගැළපෙන ආදර්ශ වාහන මෙන්න.',
        singlish: 'Oyata galapena demo wahana mewa.',
        mixed: 'ඔයාගේ search එකට ගැළපෙන demo vehicles මෙන්න.',
      }[language];
      const clarification = key === '/clarify' || /budget\s+(?:is\s+)?100[.!]?$/.test(key);
      const inventoryRequest = /\b(?:cars?|vehicles?|toyota|aqua|hybrid|electric|cheapest|mileage|price|compare|details|budget)\b|වාහන/u.test(key)
        || ['/many', '/expired', '/rate'].includes(key);
      if (clarification || ['/empty', '/unsupported', '/private'].includes(key)) {
        vehicles = [];
        text = clarification ? 'What is your budget in rupees, lakhs, or millions?'
          : key === '/empty' ? 'No available vehicles match those requirements. Would you like to adjust a filter?'
          : key === '/private' ? 'I can help with public listings. Customer records are private.'
          : 'I don’t have verified information about that. Please check with the sales team.';
      } else if (/compare/.test(key)) {
        text = 'The two available synthetic listings are shown below. Compare their exact listed prices and verified specifications.';
      } else if (/details|mileage/.test(key) && vehicles.length === 1 && vehicles[0].mileage != null) {
        text = `${vehicles[0].title} has a listed mileage of ${vehicles[0].mileage.toLocaleString('en-LK')} km.`;
      } else if (!inventoryRequest) {
        vehicles = [];
        text = 'Tell me which vehicle, budget, or listing detail you’d like to explore in this preview.';
      }
      if (vehicles.length) last = vehicles;
      return { reply: readReply({ requestId: '0'.repeat(32), message: text, language, vehicles,
        clarificationRequired: clarification }), expired };
    },
  };
}
