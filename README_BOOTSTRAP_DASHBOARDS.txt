EAT2Go Bootstrap Dashboard Update

WHAT CHANGED
- Added Bootstrap 5.3.3 CDN to the customer app, login, registration, catalog, OAuth callback and dashboard pages.
- Added Bootstrap Icons to the role-aware dashboard.
- Rebuilt dashboard.php as a responsive Bootstrap dashboard with distinct customer, delivery rider, staff, store and admin workspace views.
- Kept the existing EAT2Go orange/white branding and accessibility focus styles.
- Fixed the welcome logo path to use the included eat2go-logo.png.

INSTALL
1. Back up C:\xampp\htdocs\EAT2Go.
2. Extract this folder into C:\xampp\htdocs\EAT2Go.
3. Keep your existing database; no SQL import is required for these UI changes.
4. Start Apache and MySQL in XAMPP.
5. Open http://localhost/EAT2Go/

NOTE ABOUT FIGMA
The supplied Figma URL could not be accessed by this environment, so this update uses the EAT2Go reference screens and project styles available in this conversation. It is not claimed to be a pixel-perfect recreation of unseen Figma frames. For a precise frame-by-frame match, export screenshots of the relevant Figma dashboard frames and share them.

BOOTSTRAP
Bootstrap 5.3.3 and Bootstrap Icons are loaded from jsDelivr CDN, so internet access is needed for those assets.

CURRENT STATUS
This file records the original Bootstrap dashboard update; it is not the current feature or deployment checklist. The main Native PHP app has since gained database-backed dashboard workflows. Use README_XAMPP.txt for the current app setup and known limitations. This does not mean the app is production-ready.

LOGO UPDATE
- Added the provided EAT2Go Lianga, Surigao del Sur logo as eat2go-logo.png in the project root and assets/eat2go-logo.png.
- The welcome page uses the root logo file; assets/eat2go-logo.png is included for pages that use the assets folder.


OFFICIAL LOGO UPDATE
The supplied EAT2Go Lianga, Surigao del Sur logo is saved as eat2go-logo.png and assets/eat2go-logo.png. The welcome/splash screen, customer navigation, login, registration, catalog, dashboards, and OAuth error page use the logo from the assets folder.
