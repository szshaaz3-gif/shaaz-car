# Drivemate deployment on InfinityFree

## 1. Create the hosting database
In the InfinityFree Control Panel, open **MySQL Databases** and create a database.
Copy the exact MySQL hostname, database name, username, and password shown there.
Do not use localhost unless the control panel explicitly shows it.

## 2. Configure database credentials
Upload `config/database.local.php.example` as `config/database.local.php`.
Edit the new `database.local.php` and replace all four placeholders with the exact values from the control panel.
Do not commit or publish `database.local.php`.

## 3. Import the schema
Open phpMyAdmin from the InfinityFree Control Panel. Select the database you created, then use **Import** to import `database.sql`.
This deployment copy of the SQL file does not create/select a database and does not drop existing tables.
Import only into a new, empty database. If tables already exist, back them up and inspect them before importing.

## 4. Upload the application
Upload the contents of the repository into the domain's `htdocs` directory.
The `index.php` file must be directly inside `htdocs`, not inside an extra project folder.
Do not upload the `.git` folder.

## 5. Test
Open your domain. Test the home page, car listing, customer registration/login, admin login, driver login, booking, and image uploads.
If you see a database error, re-check the four values in `config/database.local.php`.

## Security
- Keep `config/database.local.php` private.
- Do not expose `install.php` or run it on a populated database.
- Keep a backup before importing or changing production data.
- Use HTTPS for the domain.
