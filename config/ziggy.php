<?php

/*
| Rute yang dikirim ke browser untuk helper route() di React. REST API dan rute internal
| tidak perlu diketahui frontend web.
*/
return [
    'except' => ['api.*', 'sanctum.*', 'storage.*', 'ignition.*', '_inertia.*'],
];
