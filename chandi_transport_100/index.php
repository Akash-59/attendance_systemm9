<?php
/**
 * Home / role gateway — Chandi University Transport Management System.
 * Deliberately a single static file: no DB call here, just navigation,
 * so this page always loads even if the database isn't configured yet.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Chandi Transport — University of Sindh</title>
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
<meta name="description" content="University of Sindh Transport Management System — live bus tracking for students, trip control for drivers, fleet management for admins.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
  :root{
    --ink:#0b2545;         /* night route-map background */
    --ink-2:#123a6b;
    --line:#3f7fc4;        /* route-line blue */
    --accent:#f7a600;      /* amber — matches the app's live/ETA accent */
    --paper:#f6f9fd;       /* card surface */
    --paper-ink:#0e2038;
    --muted:#9fb4d1;
    --muted-ink:#5b6b83;
    --radius:18px;
  }
  *{box-sizing:border-box;}
  html,body{margin:0;padding:0;}
  body{
    font-family:'Inter',system-ui,-apple-system,sans-serif;
    background:
      radial-gradient(ellipse 900px 500px at 15% -10%, rgba(63,127,196,0.35), transparent 60%),
      radial-gradient(ellipse 700px 500px at 110% 10%, rgba(247,166,0,0.10), transparent 55%),
      linear-gradient(180deg, var(--ink) 0%, #081a35 100%);
    color:#eaf1fb;
    min-height:100vh;
    display:flex;
    flex-direction:column;
    overflow-x:hidden;
  }

  .wrap{ max-width:1080px; margin:0 auto; padding:56px 24px 40px; flex:1; display:flex; flex-direction:column; }

  .eyebrow{
    font-size:0.78rem; font-weight:600; letter-spacing:0.14em; text-transform:uppercase;
    color:var(--accent); display:flex; align-items:center; gap:8px; margin-bottom:18px;
  }
  .eyebrow::before{ content:''; width:7px; height:7px; border-radius:50%; background:var(--accent); box-shadow:0 0 0 4px rgba(247,166,0,0.18); }

  h1{
    font-family:'Space Grotesk', sans-serif;
    font-weight:700;
    font-size:clamp(2.1rem, 5vw, 3.3rem);
    line-height:1.08;
    letter-spacing:-0.01em;
    margin:0 0 14px;
    color:#fff;
  }
  h1 em{ color:var(--accent); font-style:normal; }

  .sub{
    font-size:1.05rem; line-height:1.55; color:var(--muted);
    max-width:46ch; margin:0 0 56px;
  }

  /* ---- the route line: three roles as stops on one line ---- */
  .route{
    position:relative;
    display:grid;
    grid-template-columns:repeat(3, 1fr);
    gap:28px;
    padding-top:34px;
  }
  .route::before{
    /* the line itself, drawn behind the stop-markers */
    content:'';
    position:absolute;
    top:5px; left:calc(100%/6); right:calc(100%/6);
    height:3px;
    background:repeating-linear-gradient(90deg, var(--line) 0 10px, transparent 10px 18px);
    opacity:0.55;
  }
  .bus-runner{
    position:absolute; top:-9px; left:calc(100%/6);
    font-size:1.15rem; line-height:1;
    animation:run 7s linear infinite;
    filter:drop-shadow(0 2px 6px rgba(0,0,0,0.4));
  }
  @keyframes run{
    0%{ left:calc(100%/6); }
    45%{ left:calc(50% - 0.5em); }
    50%{ left:calc(50% - 0.5em); }
    95%{ left:calc(100% - 100%/6 - 1em); }
    100%{ left:calc(100% - 100%/6 - 1em); }
  }
  @media (prefers-reduced-motion: reduce){ .bus-runner{ animation:none; left:calc(50% - 0.5em); } }

  .stop-dot{
    position:absolute; top:-3px; left:50%; transform:translateX(-50%);
    width:11px; height:11px; border-radius:50%;
    background:var(--ink); border:2.5px solid var(--line);
  }

  .role-card{
    position:relative;
    background:var(--paper);
    color:var(--paper-ink);
    border-radius:var(--radius);
    padding:30px 24px 26px;
    text-decoration:none;
    display:flex; flex-direction:column;
    box-shadow:0 18px 40px -18px rgba(0,0,0,0.55);
    transition:transform 0.22s ease, box-shadow 0.22s ease;
  }
  .role-card:hover, .role-card:focus-visible{
    transform:translateY(-5px);
    box-shadow:0 24px 48px -16px rgba(0,0,0,0.6);
  }
  .role-card:focus-visible{ outline:3px solid var(--accent); outline-offset:3px; }

  .role-icon{
    width:46px; height:46px; border-radius:12px;
    display:flex; align-items:center; justify-content:center;
    font-size:1.4rem; margin-bottom:16px;
    background:var(--ink); color:var(--accent);
  }
  .role-card h2{
    font-family:'Space Grotesk', sans-serif;
    font-size:1.28rem; margin:0 0 8px; color:var(--paper-ink);
  }
  .role-card p{
    font-size:0.92rem; line-height:1.5; color:var(--muted-ink);
    margin:0 0 20px; flex:1;
  }
  .role-cta{
    font-size:0.86rem; font-weight:700;
    display:inline-flex; align-items:center; gap:6px;
    color:var(--ink-2);
  }
  .role-card .arrow{ transition:transform 0.18s ease; }
  .role-card:hover .arrow{ transform:translateX(4px); }

  .role-card.student .role-icon{ color:#f7a600; }
  .role-card.driver  .role-icon{ color:#5ec2a8; }
  .role-card.admin   .role-icon{ color:#7aa8f7; }

  footer{
    max-width:1080px; margin:0 auto; padding:0 24px 28px;
    display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;
    font-size:0.78rem; color:var(--muted); opacity:0.8;
  }

  @media (max-width: 760px){
    .route{ grid-template-columns:1fr; gap:18px; padding-top:0; }
    .route::before, .bus-runner, .stop-dot{ display:none; }
    .sub{ margin-bottom:36px; }
  }
</style>
</head>
<body>

  <div class="wrap">
    <div class="eyebrow">University of Sindh · Transport Management</div>
    <h1>Pick your <em>stop</em>.</h1>
    <p class="sub">One system, three platforms — track your bus live, run your route, or manage the whole fleet.</p>

    <div class="route">
      <div class="bus-runner" aria-hidden="true">🚌</div>

      <a class="role-card student" href="student/index.html">
        <span class="stop-dot" aria-hidden="true"></span>
        <div class="role-icon">🎓</div>
        <h2>Student</h2>
        <p>See your bus move in real time, check its ETA, and know exactly when to head to your stop.</p>
        <span class="role-cta">Find my bus <span class="arrow">→</span></span>
      </a>

      <a class="role-card driver" href="driver/index.html">
        <span class="stop-dot" aria-hidden="true"></span>
        <div class="role-icon">🧭</div>
        <h2>Driver</h2>
        <p>Start your trip, share live GPS automatically, and send an SOS if something goes wrong.</p>
        <span class="role-cta">Start my shift <span class="arrow">→</span></span>
      </a>

      <a class="role-card admin" href="admin/login.html">
        <span class="stop-dot" aria-hidden="true"></span>
        <div class="role-icon">🗺️</div>
        <h2>Admin</h2>
        <p>Manage buses, routes and schedules, and watch the whole fleet move on one live map.</p>
        <span class="role-cta">Open dashboard <span class="arrow">→</span></span>
      </a>
    </div>
  </div>

  <footer>
    <span>Chandi Transport &middot; University of Sindh</span>
    <span>Built for students, drivers &amp; the transport office</span>
  </footer>

</body>
</html>
