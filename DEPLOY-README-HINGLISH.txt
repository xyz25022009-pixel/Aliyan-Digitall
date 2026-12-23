ALIYAN PORTAL - RENDER DEPLOYMENT PACKAGE

IMPORTANT
- This project is PHP + SQLite. It is configured for Render using Docker.
- Render persistent disk is mounted at /var/data so SQLite database and uploaded customer files persist across deploys.
- This is a prepared deployment package, not a live/published website.
- Do not publish real customer documents or collect real payments until a qualified security review is completed.

WHAT WAS ADDED/CHANGED
- Dockerfile: PHP 8.3 + Apache + pdo_sqlite + mbstring; fileinfo is included in PHP image.
- start.sh: creates and grants access to persistent data directory at startup.
- render.yaml: Render web service and persistent disk configuration.
- config.php: reads configuration from Render environment variables; no public default setup secret.
- admin.php: blocks first-admin setup if SETUP_KEY is missing.

ANDROID STEPS (high level)
1. Create a GitHub repository named aliyan-portal.
2. Extract this ZIP on Android using a trusted archive app or a file manager with Extract support.
3. Upload the CONTENTS of the extracted folder to the repository root. Do not upload the ZIP as a single file and do not create an extra nested folder.
4. On Render, create a new Blueprint and connect this GitHub repository. Render reads render.yaml.
5. Set a long random SETUP_KEY in Render's environment settings. Keep it private. Optionally set KENDRA_ID and CONTACT.
6. Deploy and wait for the service to become live.
7. Open https://YOUR-SERVICE.onrender.com/admin.php and create the first admin using the same SETUP_KEY, a chosen admin username, and a strong password of at least 10 characters.
8. After admin creation, sign in and add/test services.

NOTES
- Render's persistent disk is a paid feature and the blueprint uses the Starter plan. Confirm current pricing before creating the service.
- Vercel is not needed for this PHP application. Do not deploy the PHP backend to Vercel as a static site.
- The app currently has no OTP/SMS verification. Password reset is handled by the admin.
- The source app has not yet undergone a full security audit or live deployment test.
