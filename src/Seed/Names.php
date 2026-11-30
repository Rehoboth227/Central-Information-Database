<?php
declare(strict_types=1);

namespace Cis\Seed;

/** Common Nigerian names by tradition, used only to build fictitious people. */
final class Names
{
    public const FIRST = [
        'yoruba' => [
            'M' => ['Adebayo', 'Olumide', 'Tunde', 'Segun', 'Kunle', 'Babatunde', 'Femi', 'Oluwaseun', 'Ayodele', 'Kayode', 'Damilola', 'Gbenga', 'Adewale', 'Tobi', 'Ifeoluwa', 'Akinwale', 'Oladipo', 'Rotimi'],
            'F' => ['Folake', 'Funmilayo', 'Yetunde', 'Bisola', 'Titilayo', 'Adunni', 'Omolara', 'Temitope', 'Abimbola', 'Kemi', 'Morenike', 'Oluwakemi', 'Bukola', 'Ronke', 'Ifeoma', 'Adeola', 'Simisola', 'Toyin'],
        ],
        'igbo' => [
            'M' => ['Chinedu', 'Emeka', 'Obinna', 'Ikechukwu', 'Chukwuemeka', 'Nnamdi', 'Uchenna', 'Kelechi', 'Chidi', 'Ifeanyi', 'Somto', 'Ebuka', 'Okechukwu', 'Tochukwu'],
            'F' => ['Ngozi', 'Chiamaka', 'Adaeze', 'Nneka', 'Chioma', 'Uchechi', 'Amarachi', 'Obiageli', 'Ifunanya', 'Chinwe', 'Ezinne', 'Nkechi', 'Onyinye', 'Kosisochukwu'],
        ],
        'hausa' => [
            'M' => ['Abubakar', 'Usman', 'Ibrahim', 'Musa', 'Aliyu', 'Sani', 'Yusuf', 'Bello', 'Garba', 'Abdullahi', 'Haruna', 'Kabiru', 'Nasiru', 'Shehu'],
            'F' => ['Aisha', 'Fatima', 'Hadiza', 'Zainab', 'Amina', 'Hauwa', 'Maryam', 'Binta', 'Rukayya', 'Halima', 'Safiya', 'Khadija', 'Asabe', 'Ladi'],
        ],
        'other' => [
            'M' => ['Terver', 'Ochuko', 'Efosa', 'Ekpo', 'Oghenekaro', 'Inyang', 'Ejiro', 'Aondona', 'Bassey', 'Osaze', 'Danjuma', 'Godwin'],
            'F' => ['Mfon', 'Ese', 'Ivie', 'Idara', 'Nseobong', 'Doosuur', 'Oghenefejiro', 'Uyai', 'Osas', 'Ene', 'Mercy', 'Blessing'],
        ],
    ];

    public const LAST = [
        'yoruba' => ['Adeyemi', 'Ogunleye', 'Balogun', 'Adebayo', 'Odunsi', 'Oladipo', 'Akinola', 'Ogunbiyi', 'Olawale', 'Afolabi', 'Oyelaran', 'Adesanya', 'Bamidele', 'Fashola', 'Ogundipe', 'Alabi', 'Oyewole', 'Ajayi', 'Ojo', 'Adeleke'],
        'igbo' => ['Okafor', 'Eze', 'Nwosu', 'Okeke', 'Obi', 'Nwankwo', 'Chukwu', 'Onyekachi', 'Okonkwo', 'Anyanwu', 'Ibe', 'Ezeani', 'Nwachukwu', 'Uzor'],
        'hausa' => ['Mohammed', 'Abdullahi', 'Bello', 'Lawal', 'Suleiman', 'Yakubu', 'Danladi', 'Garba', 'Umar', 'Shehu', 'Aminu', 'Sadiq', 'Idris', 'Tanko'],
        'other' => ['Tor', 'Edet', 'Okon', 'Iyamu', 'Omoregie', 'Ugbe', 'Akpan', 'Iorliam', 'Ochai', 'Ekanem', 'Oghene', 'Agbo'],
    ];
}
