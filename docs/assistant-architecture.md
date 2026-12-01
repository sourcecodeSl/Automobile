# Assistant architecture

```mermaid
flowchart LR
    A[React public chat] --> B[Local PHP assistant endpoint]
    B --> C[Session and customer requirement validation]
    C --> D[Deterministic advisory handling]
    C --> E[Optional Gemini provider]
    E --> F[Validated read-only inventory tools]
    D --> F
    F --> G[Public MySQL views]
    F --> H[PHP grounded reply renderer]
    H --> A
```

`AssistantTurn.php` establishes exact price boundaries in integer cents. A strict comparison becomes an inclusive SQL comparison one cent lower or higher. An ambiguous unit triggers clarification. `AssistantConversation.php` keeps hard constraints, contextual listing IDs, priorities and preferences in the PHP session. PHP validates proposed tool arguments and rechecks current stock. `AssistantAdvice.php` handles supported local recommendations, exclusions, handover and guidance. `AssistantReply.php` renders current SQL facts.

The assistant reader has SELECT only on `assistant_public_vehicles` and `assistant_public_images`. The views project approved sale listings and media from `sale_vehicles` and `sale_vehicle_images`. The available projection excludes reserved and sold listings. Prices use DECIMAL(14,2) and are sent as decimal strings. The isolated demo connection uses utf8mb4. The existing business application uses a distinct database account and API surface.

Negative requirements remove listings before ranking. Missing values cannot satisfy hard exclusions. Soft preferences rank known matches without removing otherwise eligible vehicles. The selected price, mileage or manufacture-year order breaks score ties, followed by listing ID. Empty results invite an authorized change. Finance, appointments and negotiations require staff follow-up. The [final testing report](assistant-final-testing-report.md) documents verified coverage and remaining limits.
