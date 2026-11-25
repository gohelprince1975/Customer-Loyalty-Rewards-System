# Assumptions

The assignment leaves several business and deployment details open. These are the choices made for this first version.

| Open question | Assumption | Why |
|---|---|---|
| What proves purchase? | Every sealed product box has one unique code printed on an insert inside the box. | It ties earning points to access to the purchased product, works without a receipt-upload workflow, and is straightforward to test. |
| How are codes produced and redeemed? | The owner creates batches in the dashboard before packaging. Each code is random, one-use, and earns the points set for its batch. | Batch creation lets the factory label products consistently; a single-use claim prevents reuse. |
| What is the code strength? | A code contains 128 random bits, formatted for printing and keyed in by hand. | It is impractical to guess at this program's scale while remaining manageable to type. |
| What customer identity is needed? | A customer registers with a name, email, and password. Email addresses are unique, and accounts are not shared. | A durable account is needed to retain a balance and protect a member's voucher history. |
| Is email verified? | No email delivery or verification is included. Possession of an email address is not treated as proof of purchase; the box code is. | The brief does not specify mail delivery or verification. Omitting it keeps the demo self-contained; a public deployment should add verified email recovery and verification. |
| How many points does each purchase earn? | The owner chooses points per code batch; the setup form defaults to 100. | Product prices and margins were not provided, so a fixed business rule would be arbitrary. |
| What are rewards and their costs? | The owner can create, pause, or reactivate point-priced rewards. Three sample rewards are preloaded when the database is first created. | It demonstrates redemption while leaving real costs and fulfillment with the factory owner. |
| What does redemption deliver? | Redemption issues a unique voucher code to the member. Fulfillment or discount application is performed by the factory outside this app. | No e-commerce, shipping, or point-of-sale integration was specified. |
| How is an owner identified? | One owner password is configured in a private `.env` file; there are no owner accounts or password-reset flow. | The brief describes one factory owner, not a team or identity provider. |
| What persistence/deployment is expected? | A single PHP application and local SQLite database, with the database outside the web root. | PHP and SQLite are available in the target XAMPP environment, and SQLite avoids adding a database server or dependencies. |
| What operating protections are included? | HTTPS is expected in production; state-changing requests require CSRF tokens, sessions use HTTP-only/SameSite cookies, and sign-in/code attempts are rate-limited by client IP. | These are basic safeguards for the customer and owner workflows without introducing an external service. |
| What privacy/reporting is needed? | The owner can see member email addresses in recent claim activity and sees only the latest 12 code rows and 12 activity rows. No export or deletion workflow is included. | This supports basic monitoring while keeping the first version's dashboard focused; retention, consent, and export policies need owner input before public launch. |
| Which languages/currencies apply? | English UI and points (no currency conversion). | No market, language, or pricing details were supplied. |
| How are lost passwords or codes handled? | There is no password reset or code reissue flow. A code is shown only once when generated; the owner must store/print it safely. | Email delivery and secure recovery workflows are outside the brief. Reissuing used codes would weaken one-time protection. |
