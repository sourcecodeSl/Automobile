# Offline demonstration

Use the scripted PHP and real frontend commands in the [installation guide](assistant-installation-guide.md). Open the assistant at `http://127.0.0.1:5176` and send “Show Toyota cars up to LKR 10 million.” The isolated demo can show Toyota Aqua #7, LKR 8,750,000.00 and 38,000 km. Follow with a supported preference, start a new conversation, and demonstrate bare-amount clarification.

For verified multi-vehicle ranking, run `node tests/run-assistant-tools.cjs --day9 --browser`. The test uses its own synthetic schema and captures desktop ranking and mobile comparison screenshots. The preview at 5175 can demonstrate the layout if PHP is unavailable. Label the selected demonstration mode clearly. Do not present fixture output as live Gemini evidence.
