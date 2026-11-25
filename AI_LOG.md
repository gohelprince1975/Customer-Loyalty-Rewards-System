# AI log

This log records the important AI-assisted design and implementation interactions for this assignment, including decisions made after reviewing the generated design/code. It is not a claim that the first suggestion was always correct.

1. **Prompt — “Design and develop a loyalty system for a factory that sells products in boxes. Address purchase proof, fraud/code reuse, and owner management.”**  
   The implementation narrowed the unspecified purchase-proof flow to a one-time code inside each box, with the owner generating production batches and setting points per batch. I recorded this, and other open questions, in `ASSUMPTIONS.md`.

2. **Initial AI design was wrong — raw box-code storage.**  
   My first sketch compared the submitted code to a clear-text code stored in the database. That would expose every unused reward code in a database leak. I caught this while reviewing the data model and changed it to store a SHA-256 hash of a cryptographically random 128-bit code; the raw code is returned once at batch creation. The automated test checks the stored value is a hash, not the printable code.

3. **Prompt — “Build the code claim flow and stop a code from being reused.”**  
   An early version of the logic checked whether a code was unused, then marked it used and credited points as separate operations. I recognized the check-then-update race could let two near-simultaneous claims pass the check. The final implementation uses an SQLite immediate transaction and a conditional update, and the replay test confirms a second claim cannot credit points.

4. **Prompt — “Give customers a safe account and keep balances auditable.”**  
   Customer registration uses a unique case-insensitive email and a modern PHP password hash. Claims and redemptions update the current balance together with a ledger record. Failed redemptions are checked for a unchanged balance.

5. **Implementation mistake caught — generated codes were lost after rendering the owner view.**  
   My first browser success handler rendered the updated owner dashboard before writing generated codes into the previous page's DOM element. Re-rendering replaces that element, so the flow could fail after successfully creating codes. I caught this by tracing the actual submit-handler order and corrected it to render the dashboard first, then display the one-time code batch in the new element.

6. **Prompt — “Add the factory owner's reward and monitoring controls.”**  
   I added an owner-only overview, one-time code batches, reward creation and pause/reactivate controls, and recent member activity. I checked the state-changing routes for owner/customer authorization and CSRF validation rather than relying only on hidden dashboard controls.

7. **Prompt — “Document the assumptions, architecture, setup, and test evidence required by the assignment.”**  
   I added the four required project documents plus a no-secret `.env.example`. The test suite uses in-memory SQLite so it exercises real claim, replay, ledger, redemption, and owner-summary logic without creating a local data file or requiring external services.
