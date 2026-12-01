# Final project report

D&N Automart's assistant helps shoppers discover stock, clarify a price range, compare current listings and contact the dealership. It reduces repetitive inventory questions while preserving staff control over bookings, finance and purchasing.

The delivered system includes responsive chat, exact budget filtering, read-only inventory tools, and resumable Gemini evaluation. The historical benchmark recorded 61/90 strict passes. The first Group A retest recorded 9 strict and 11 functional passes across 11 cases. See the [historical evaluation report](assistant-live-evaluation.md).

The final evidence supports offline functionality on the isolated synthetic environment. It cannot establish current model accuracy, conversion lift or throughput under production load. Future work is conditional on closing the release gates. Priorities are server-side admin authorization, staging MariaDB, live multilingual evaluation, assistive technology testing and larger inventory/load checks. See the [test report](assistant-final-testing-report.md) and [handover checklist](assistant-handover-checklist.md).
