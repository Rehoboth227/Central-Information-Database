<?php
declare(strict_types=1);

namespace Cis\Seed;

/** Pilot territories and their local government areas (FCT: area councils). */
final class Geography
{
    public const TERRITORIES = [
        'lagos' => [
            'state' => 'Lagos',
            'lgas' => [
                'Agege', 'Ajeromi-Ifelodun', 'Alimosho', 'Amuwo-Odofin', 'Apapa', 'Badagry', 'Epe',
                'Eti-Osa', 'Ibeju-Lekki', 'Ifako-Ijaiye', 'Ikeja', 'Ikorodu', 'Kosofe', 'Lagos Island',
                'Lagos Mainland', 'Mushin', 'Ojo', 'Oshodi-Isolo', 'Shomolu', 'Surulere',
            ],
            // Share of residents by name tradition (synthetic, approximate).
            'mix' => ['yoruba' => 60, 'igbo' => 25, 'hausa' => 8, 'other' => 7],
            'banked' => 70,
        ],
        'osun' => [
            'state' => 'Osun',
            'lgas' => [
                'Aiyedaade', 'Aiyedire', 'Atakumosa East', 'Atakumosa West', 'Boluwaduro', 'Boripe',
                'Ede North', 'Ede South', 'Egbedore', 'Ejigbo', 'Ife Central', 'Ife East', 'Ife North',
                'Ife South', 'Ifedayo', 'Ifelodun', 'Ila', 'Ilesa East', 'Ilesa West', 'Irepodun',
                'Irewole', 'Isokan', 'Iwo', 'Obokun', 'Odo Otin', 'Ola Oluwa', 'Olorunda', 'Oriade',
                'Orolu', 'Osogbo',
            ],
            'mix' => ['yoruba' => 92, 'igbo' => 3, 'hausa' => 3, 'other' => 2],
            'banked' => 50,
        ],
        'fct' => [
            'state' => 'FCT',
            'lgas' => ['Abaji', 'Bwari', 'Gwagwalada', 'Kuje', 'Kwali', 'Municipal Area Council'],
            'mix' => ['hausa' => 35, 'igbo' => 20, 'yoruba' => 20, 'other' => 25],
            'banked' => 60,
        ],
    ];

    public const STREETS = [
        'Adeola Odeku Street', 'Allen Avenue', 'Awolowo Road', 'Herbert Macaulay Way', 'Ahmadu Bello Way',
        'Aminu Kano Crescent', 'Station Road', 'Market Road', 'Church Street', 'Mosque Road', 'School Road',
        'Old Ife Road', 'Gbongan Road', 'Okuku Road', 'Ogo Oluwa Street', 'Unity Close', 'Independence Avenue',
        'Ademola Adetokunbo Crescent', 'Lake Chad Crescent', 'Palace Road', 'Hospital Road', 'Ring Road',
    ];
}
