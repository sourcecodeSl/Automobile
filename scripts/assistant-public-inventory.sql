CREATE ALGORITHM=TEMPTABLE SQL SECURITY DEFINER VIEW assistant_public_vehicles AS
SELECT id, title, make, model, year, mileage, fuel_type, transmission, engine_cc,
       color, vehicle_condition, price, status, sort_order,
       CASE WHEN cover_path REGEXP '^backend/uploads/sale_vehicles/[a-zA-Z0-9_-]+[.](jpg|jpeg|png|webp)$'
            THEN cover_path ELSE NULL END AS cover_key
FROM sale_vehicles
WHERE BINARY status = 'available';

CREATE ALGORITHM=TEMPTABLE SQL SECURITY DEFINER VIEW assistant_public_images AS
SELECT i.id, i.vehicle_id, i.sort_order, i.file_path AS image_key
FROM sale_vehicle_images AS i
JOIN assistant_public_vehicles AS v ON v.id = i.vehicle_id
WHERE i.file_path REGEXP '^backend/uploads/sale_vehicles/[a-zA-Z0-9_-]+[.](jpg|jpeg|png|webp)$';
