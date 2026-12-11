# Smart Pill Dispenser

PHP + PostgreSQL (Neon), hosted on Vercel as a container (FrankenPHP).

## 1. Database (Neon, PostgreSQL)
1. Create a free project at neon.com (Singapore region).
2. Run `database/schema.sql` in the SQL Editor.
3. Click **Connect** and copy the connection string (this is DATABASE_URL).

Note: a device that polls all day keeps the database awake and can use up the free compute hours.

## 2. GitHub
    git init
    git add .
    git commit -m "Smart Pill Dispenser"
    git branch -M main
    git remote add origin https://github.com/YOUR_USERNAME/pillbox.git
    git push -u origin main

## 3. Vercel
1. Add New > Project > import the repo (preset: Container).
2. Add the variables from `.env.example` under Environment Variables.
3. Set the Function Region to Singapore (sin1), then Deploy.
4. Open the site and register immediately: the FIRST account becomes the patient (owner).

## 4. ESP32
Use the production domain with HTTPS and the new DEVICE_KEY:

    #include <WiFiClientSecure.h>
    #include <HTTPClient.h>

    WiFiClientSecure client;
    client.setInsecure();   // skips certificate check; use setCACert() for real security
    HTTPClient http;
    http.begin(client, "https://YOUR-PROJECT.vercel.app/cmd.php?key=YOUR_KEY");
    int code = http.GET();

Poll cmd.php every 5 seconds or slower to stay within the free limits.
