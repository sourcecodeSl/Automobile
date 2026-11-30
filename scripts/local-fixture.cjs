const fs = require('node:fs')
const path = require('node:path')

const root = path.resolve(__dirname, '..')
const dump = fs.readFileSync(path.join(root, 'chalcepi_automobile.sql'), 'utf8')
const schema = Array.from(dump.matchAll(/^CREATE TABLE `[a-z_]+` \([\s\S]*?^\) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;|^ALTER TABLE `[a-z_]+`\r?\n(?:  (?:ADD|MODIFY) [^\r\n]*\r?\n)*  (?:ADD|MODIFY) [^\r\n]*;\r?$/gm), match => match[0])
const createCount = schema.filter(statement => statement.startsWith('CREATE')).length
const alterCount = schema.length - createCount
if (createCount !== 30 || alterCount !== (dump.match(/^ALTER TABLE /gm) ?? []).length) {
  throw new Error('Unexpected dump schema shape. Review the dump before generating a fixture.')
}

// Reset the mode for the schema import only. No company INSERT statements are copied.
const seed = `
INSERT INTO sale_vehicles
  (title, make, model, year, mileage, fuel_type, transmission, engine_cc, color, vehicle_condition, price, description, cover_path, status, sort_order)
VALUES
  ('Demo Toyota Aqua', 'Toyota', 'Aqua', 2021, 38000, 'Hybrid', 'Automatic', 1500, 'White', 'Used', 8750000, 'Synthetic local listing.', 'backend/uploads/local-demo/vehicle.png', 'available', 2),
  ('Demo Honda Fit', 'Honda', 'Fit', 2020, 54000, 'Petrol', 'Automatic', 1300, 'Blue', 'Used', 7650000, 'පරීක්ෂණ වාහනය — Sinhala and English 🚗', 'backend/uploads/local-demo/vehicle.png', 'reserved', 1);
INSERT INTO sale_vehicle_images (vehicle_id, file_path, sort_order)
SELECT id, 'backend/uploads/local-demo/vehicle.png', 1 FROM sale_vehicles WHERE title = 'Demo Toyota Aqua';
INSERT INTO make_models (id, name) VALUES ('demo-toyota', 'Toyota');
INSERT INTO vehicle_models (id, make_model_id, name, engine_capacity, year)
VALUES ('demo-aqua', 'demo-toyota', 'Aqua', '1500', 2021);
INSERT INTO hero_slides (slot, file_path, alt_text)
VALUES (1, 'backend/uploads/local-demo/vehicle.png', 'Local demo vehicle');
INSERT INTO site_feedback (name, city, rating, message, is_approved)
VALUES ('Demo Visitor', 'Demo City', 5, 'ස්තුතියි — Thank you', 1);
`
const localDir = path.join(root, '.local-dev')
const mediaDir = path.join(root, 'backend', 'uploads', 'local-demo')
fs.mkdirSync(localDir, { recursive: true })
fs.mkdirSync(mediaDir, { recursive: true })
fs.copyFileSync(path.join(root, 'front end', 'public', 'hero-car.png'), path.join(mediaDir, 'vehicle.png'))
fs.writeFileSync(path.join(localDir, 'fixture.sql'), 'SET NAMES utf8mb4;\n' + schema.join('\n') + '\n' + seed)
console.log(`Prepared ${createCount} tables, ${alterCount} index/constraint statements and synthetic rows.`)

const refs = new Set(Array.from(dump.matchAll(/'(backend\/uploads\/[a-z0-9_./-]+\.(?:jpe?g|png|webp|gif))'/gi), match => match[1]))
const byFolder = {}
for (const ref of refs) {
  const folder = ref.split('/')[2]
  const count = byFolder[folder] ??= { references: 0, present: 0, missing: 0 }
  count.references++
  count[fs.existsSync(path.join(root, ref)) ? 'present' : 'missing']++
}
console.log(JSON.stringify(byFolder, null, 2))
