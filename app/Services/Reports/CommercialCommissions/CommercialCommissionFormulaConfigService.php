<?php

namespace App\Services\Reports\CommercialCommissions;

use App\Models\CommercialCommissionMonthSetting;
use App\Models\ReportUser;
use App\Models\SalesforceOpportunity;
use App\Models\SalesforceUser;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CommercialCommissionFormulaConfigService
{
    public const VERSION = '2026-12-17.1';

    /**
     * Independent version for the appraiser speed rule. It allows closure
     * validation to target only old candidates containing Cambio purchases.
     */
    public const APPRAISER_SPEED_RULE_VERSION = '2026-12-21.1';

    private const PREVIOUS_VERSION = '2026-12-14.1';

    private const ECONOMIC_OPPORTUNITY_EXCLUSION_SCOPES = [
        'commercials',
        'delegations',
        'area_manager',
    ];

    /**
     * Legacy keys are kept as an immutable compatibility catalogue. New
     * Area Managers use a stable ReportUser identity (report-user-{id}); the
     * visible name is never used as an identity or merge key.
     */
    private const AREA_MANAGER_DEFINITIONS = [
        'david-baeza' => 'David Baeza',
        'nicolas-fernandez' => 'Nicolas Fernandez',
        'kosta-plamenov' => 'Kosta Plamenov',
        'luis-lopez' => 'Luis Lopez',
    ];

    private const AREA_MANAGER_BOOTSTRAP_ASSIGNMENTS = [
        '2026-04' => [
            'alicante' => ['label' => 'Alicante', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 35, 'benefit' => 33320, 'guarantee' => 11900, 'purchases' => 28]],
            'murcia' => ['label' => 'Murcia', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 35, 'benefit' => 33320, 'guarantee' => 11900, 'purchases' => 16]],
            'valencia' => ['label' => 'Valencia', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 30, 'benefit' => 31416, 'guarantee' => 10200, 'purchases' => 16]],
            'paterna' => ['label' => 'Paterna', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 30, 'benefit' => 28560, 'guarantee' => 10200, 'purchases' => 27]],
            'sedavi' => ['label' => 'Sedavi', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 30, 'benefit' => 28560, 'guarantee' => 12750, 'purchases' => 18]],
            'castellon' => ['label' => 'Castellon', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 20, 'benefit' => 19040, 'guarantee' => 6800, 'purchases' => 10]],
            'villareal' => ['label' => 'Villareal', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 25, 'benefit' => 26775, 'guarantee' => 8500, 'purchases' => 15]],
            'elche' => ['label' => 'Elche', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 20, 'benefit' => 19040, 'guarantee' => 8500, 'purchases' => 12]],
            'alcoy' => ['label' => 'Alcoy', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 20, 'benefit' => 22848, 'guarantee' => 10200, 'purchases' => 12]],
            'bilbao' => ['label' => 'Bilbao', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 40, 'benefit' => 38080, 'guarantee' => 13600, 'purchases' => 24]],
            'fontellas' => ['label' => 'Fontellas', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 30, 'benefit' => 28560, 'guarantee' => 10200, 'purchases' => 15]],
            'pamplona' => ['label' => 'Pamplona', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 40, 'benefit' => 38080, 'guarantee' => 13600, 'purchases' => 20]],
            'san-sebastian' => ['label' => 'San Sebastian', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 25, 'benefit' => 23800, 'guarantee' => 10625, 'purchases' => 15]],
            'zaragoza' => ['label' => 'Zaragoza', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 45, 'benefit' => 42840, 'guarantee' => 15300, 'purchases' => 27]],
            'gijon' => ['label' => 'Gijon', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 30, 'benefit' => 29988, 'guarantee' => 12750, 'purchases' => 18]],
            'a-coruna' => ['label' => 'A Coruna', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 30, 'benefit' => 31416, 'guarantee' => 12750, 'purchases' => 18]],
            'valladolid' => ['label' => 'Valladolid', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 30, 'benefit' => 28560, 'guarantee' => 12750, 'purchases' => 18]],
            'badalona' => ['label' => 'Badalona', 'manager_key' => 'luis-lopez', 'objectives' => ['deliveries' => 25, 'benefit' => 23800, 'guarantee' => 8500, 'purchases' => 18]],
            'girona' => ['label' => 'Girona', 'manager_key' => 'luis-lopez', 'objectives' => ['deliveries' => 30, 'benefit' => 28560, 'guarantee' => 10200, 'purchases' => 24]],
            'lleida' => ['label' => 'Lleida', 'manager_key' => 'luis-lopez', 'objectives' => ['deliveries' => 20, 'benefit' => 19040, 'guarantee' => 6800, 'purchases' => 12]],
            'llica-de-valls' => ['label' => 'Llica de Valls', 'manager_key' => 'luis-lopez', 'objectives' => ['deliveries' => 20, 'benefit' => 19040, 'guarantee' => 6800, 'purchases' => 16]],
            'manresa' => ['label' => 'Manresa', 'manager_key' => 'luis-lopez', 'objectives' => ['deliveries' => 22, 'benefit' => 20944, 'guarantee' => 7480, 'purchases' => 13]],
            'sant-boi' => ['label' => 'Sant Boi', 'manager_key' => 'luis-lopez', 'objectives' => ['deliveries' => 50, 'benefit' => 59500, 'guarantee' => 25500, 'purchases' => 30]],
            'alcala-de-guadaira' => ['label' => 'Alcala de Guadaira', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 35, 'benefit' => 45815, 'guarantee' => 20825, 'purchases' => 21]],
            'malaga' => ['label' => 'Malaga', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 28, 'benefit' => 29322, 'guarantee' => 14280, 'purchases' => 25]],
            'malaga-centro' => ['label' => 'Malaga Centro', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 20, 'benefit' => 20944, 'guarantee' => 10200, 'purchases' => 12]],
            'sevilla' => ['label' => 'Sevilla', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 40, 'benefit' => 42840, 'guarantee' => 20400, 'purchases' => 28]],
            'palma' => ['label' => 'Palma', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 40, 'benefit' => 38080, 'guarantee' => 20400, 'purchases' => 30]],
            'alcobendas' => ['label' => 'Alcobendas', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 25, 'benefit' => 23800, 'guarantee' => 10625, 'purchases' => 20]],
            'rivas' => ['label' => 'Rivas', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 50, 'benefit' => 47600, 'guarantee' => 17000, 'purchases' => 30]],
            'torrejon-de-ardoz' => ['label' => 'Torrejon de Ardoz', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 50, 'benefit' => 47600, 'guarantee' => 17000, 'purchases' => 30]],
            'collado-villalba' => ['label' => 'Collado Villalba', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 28, 'benefit' => 29322, 'guarantee' => 14280, 'purchases' => 17]],
            'dos-hermanas' => ['label' => 'Dos Hermanas', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 20, 'benefit' => 19040, 'guarantee' => 8500, 'purchases' => 12]],
        ],
        '2026-05' => [
            'alicante' => ['label' => 'Alicante', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 35, 'benefit' => 33320, 'guarantee' => 11900, 'purchases' => 28]],
            'murcia' => ['label' => 'Murcia', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 28, 'benefit' => 26656, 'guarantee' => 11900, 'purchases' => 16]],
            'valencia' => ['label' => 'Valencia', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 30, 'benefit' => 31416, 'guarantee' => 10200, 'purchases' => 16]],
            'paterna' => ['label' => 'Paterna', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 28, 'benefit' => 27989, 'guarantee' => 11900, 'purchases' => 27]],
            'sedavi' => ['label' => 'Sedavi', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 30, 'benefit' => 28560, 'guarantee' => 12750, 'purchases' => 18]],
            'castellon' => ['label' => 'Castellon', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 20, 'benefit' => 19040, 'guarantee' => 6800, 'purchases' => 10]],
            'villareal' => ['label' => 'Villareal', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 25, 'benefit' => 26775, 'guarantee' => 8500, 'purchases' => 15]],
            'elche' => ['label' => 'Elche', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 20, 'benefit' => 19040, 'guarantee' => 8500, 'purchases' => 12]],
            'alcoy' => ['label' => 'Alcoy', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 20, 'benefit' => 19992, 'guarantee' => 8500, 'purchases' => 12]],
            'bilbao' => ['label' => 'Bilbao', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 38, 'benefit' => 36176, 'guarantee' => 12920, 'purchases' => 24]],
            'fontellas' => ['label' => 'Fontellas', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 28, 'benefit' => 26656, 'guarantee' => 11900, 'purchases' => 14]],
            'pamplona' => ['label' => 'Pamplona', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 35, 'benefit' => 33320, 'guarantee' => 11900, 'purchases' => 18]],
            'san-sebastian' => ['label' => 'San Sebastian', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 20, 'benefit' => 19040, 'guarantee' => 8500, 'purchases' => 12]],
            'zaragoza' => ['label' => 'Zaragoza', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 45, 'benefit' => 42840, 'guarantee' => 15300, 'purchases' => 27]],
            'gijon' => ['label' => 'Gijon', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 30, 'benefit' => 28560, 'guarantee' => 12750, 'purchases' => 18]],
            'a-coruna' => ['label' => 'A Coruna', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 30, 'benefit' => 31416, 'guarantee' => 12750, 'purchases' => 18]],
            'valladolid' => ['label' => 'Valladolid', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 28, 'benefit' => 26656, 'guarantee' => 11900, 'purchases' => 17]],
            'badalona' => ['label' => 'Badalona', 'manager_key' => 'luis-lopez', 'objectives' => ['deliveries' => 20, 'benefit' => 19040, 'guarantee' => 8500, 'purchases' => 15]],
            'girona' => ['label' => 'Girona', 'manager_key' => 'luis-lopez', 'objectives' => ['deliveries' => 25, 'benefit' => 29750, 'guarantee' => 10625, 'purchases' => 24]],
            'lleida' => ['label' => 'Lleida', 'manager_key' => 'luis-lopez', 'objectives' => ['deliveries' => 18, 'benefit' => 17136, 'guarantee' => 7650, 'purchases' => 12]],
            'llica-de-valls' => ['label' => 'Llica de Valls', 'manager_key' => 'luis-lopez', 'objectives' => ['deliveries' => 18, 'benefit' => 17136, 'guarantee' => 7650, 'purchases' => 14]],
            'manresa' => ['label' => 'Manresa', 'manager_key' => 'luis-lopez', 'objectives' => ['deliveries' => 22, 'benefit' => 20944, 'guarantee' => 7480, 'purchases' => 13]],
            'sant-boi' => ['label' => 'Sant Boi', 'manager_key' => 'luis-lopez', 'objectives' => ['deliveries' => 55, 'benefit' => 65450, 'guarantee' => 32725, 'purchases' => 39]],
            'alcala-de-guadaira' => ['label' => 'Alcala de Guadaira', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 30, 'benefit' => 44268, 'guarantee' => 17850, 'purchases' => 18]],
            'malaga' => ['label' => 'Malaga', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 30, 'benefit' => 33558, 'guarantee' => 15300, 'purchases' => 12]],
            'malaga-centro' => ['label' => 'Malaga Centro', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 20, 'benefit' => 22848, 'guarantee' => 10200, 'purchases' => 22]],
            'sevilla' => ['label' => 'Sevilla', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 38, 'benefit' => 43411, 'guarantee' => 15504, 'purchases' => 28]],
            'palma' => ['label' => 'Palma', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 40, 'benefit' => 38080, 'guarantee' => 20400, 'purchases' => 30]],
            'alcobendas' => ['label' => 'Alcobendas', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 25, 'benefit' => 23800, 'guarantee' => 10625, 'purchases' => 20]],
            'rivas' => ['label' => 'Rivas', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 45, 'benefit' => 42840, 'guarantee' => 19125, 'purchases' => 27]],
            'torrejon-de-ardoz' => ['label' => 'Torrejon de Ardoz', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 48, 'benefit' => 45696, 'guarantee' => 16320, 'purchases' => 30]],
            'collado-villalba' => ['label' => 'Collado Villalba', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 25, 'benefit' => 26775, 'guarantee' => 10625, 'purchases' => 17]],
            'dos-hermanas' => ['label' => 'Dos Hermanas', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 15, 'benefit' => 14280, 'guarantee' => 6375, 'purchases' => 9]],
        ],
        '2026-06' => [
            'alicante' => ['label' => 'Alicante', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 35, 'benefit' => 33320, 'guarantee' => 11900, 'purchases' => 28]],
            'murcia' => ['label' => 'Murcia', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 28, 'benefit' => 26656, 'guarantee' => 11900, 'purchases' => 16]],
            'valencia' => ['label' => 'Valencia', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 30, 'benefit' => 31416, 'guarantee' => 10200, 'purchases' => 16]],
            'paterna' => ['label' => 'Paterna', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 28, 'benefit' => 26656, 'guarantee' => 10200, 'purchases' => 27]],
            'sedavi' => ['label' => 'Sedavi', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 30, 'benefit' => 28560, 'guarantee' => 10200, 'purchases' => 18]],
            'castellon' => ['label' => 'Castellon', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 20, 'benefit' => 19040, 'guarantee' => 6800, 'purchases' => 10]],
            'villareal' => ['label' => 'Villareal', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 28, 'benefit' => 27989, 'guarantee' => 9520, 'purchases' => 17]],
            'elche' => ['label' => 'Elche', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 20, 'benefit' => 17612, 'guarantee' => 8500, 'purchases' => 12]],
            'alcoy' => ['label' => 'Alcoy', 'manager_key' => 'nicolas-fernandez', 'objectives' => ['deliveries' => 18, 'benefit' => 17993, 'guarantee' => 7650, 'purchases' => 11]],
            'bilbao' => ['label' => 'Bilbao', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 35, 'benefit' => 30821, 'guarantee' => 11900, 'purchases' => 24]],
            'fontellas' => ['label' => 'Fontellas', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 30, 'benefit' => 28560, 'guarantee' => 12750, 'purchases' => 15]],
            'pamplona' => ['label' => 'Pamplona', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 35, 'benefit' => 33320, 'guarantee' => 11900, 'purchases' => 18]],
            'san-sebastian' => ['label' => 'San Sebastian', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 20, 'benefit' => 19040, 'guarantee' => 8500, 'purchases' => 12]],
            'zaragoza' => ['label' => 'Zaragoza', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 35, 'benefit' => 33320, 'guarantee' => 11900, 'purchases' => 27]],
            'gijon' => ['label' => 'Gijon', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 30, 'benefit' => 28560, 'guarantee' => 12750, 'purchases' => 18]],
            'a-coruna' => ['label' => 'A Coruna', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 28, 'benefit' => 29322, 'guarantee' => 11900, 'purchases' => 17]],
            'valladolid' => ['label' => 'Valladolid', 'manager_key' => 'kosta-plamenov', 'objectives' => ['deliveries' => 29, 'benefit' => 27608, 'guarantee' => 12325, 'purchases' => 17]],
            'badalona' => ['label' => 'Badalona', 'manager_key' => 'luis-lopez', 'objectives' => ['deliveries' => 18, 'benefit' => 17136, 'guarantee' => 7650, 'purchases' => 14]],
            'girona' => ['label' => 'Girona', 'manager_key' => 'luis-lopez', 'objectives' => ['deliveries' => 25, 'benefit' => 26775, 'guarantee' => 10625, 'purchases' => 24]],
            'lleida' => ['label' => 'Lleida', 'manager_key' => 'luis-lopez', 'objectives' => ['deliveries' => 18, 'benefit' => 17136, 'guarantee' => 7650, 'purchases' => 12]],
            'llica-de-valls' => ['label' => 'Llica de Valls', 'manager_key' => 'luis-lopez', 'objectives' => ['deliveries' => 18, 'benefit' => 17136, 'guarantee' => 7650, 'purchases' => 14]],
            'manresa' => ['label' => 'Manresa', 'manager_key' => 'luis-lopez', 'objectives' => ['deliveries' => 20, 'benefit' => 16660, 'guarantee' => 6800, 'purchases' => 12]],
            'sant-boi' => ['label' => 'Sant Boi', 'manager_key' => 'luis-lopez', 'objectives' => ['deliveries' => 55, 'benefit' => 66759, 'guarantee' => 32725, 'purchases' => 39]],
            'alcala-de-guadaira' => ['label' => 'Alcala de Guadaira', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 30, 'benefit' => 44268, 'guarantee' => 17850, 'purchases' => 18]],
            'malaga' => ['label' => 'Malaga', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 30, 'benefit' => 33558, 'guarantee' => 15300, 'purchases' => 12]],
            'malaga-centro' => ['label' => 'Malaga Centro', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 20, 'benefit' => 22848, 'guarantee' => 10200, 'purchases' => 22]],
            'sevilla' => ['label' => 'Sevilla', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 35, 'benefit' => 39984, 'guarantee' => 14280, 'purchases' => 28]],
            'palma' => ['label' => 'Palma', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 40, 'benefit' => 38080, 'guarantee' => 20400, 'purchases' => 30]],
            'alcobendas' => ['label' => 'Alcobendas', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 25, 'benefit' => 23800, 'guarantee' => 10625, 'purchases' => 20]],
            'rivas' => ['label' => 'Rivas', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 40, 'benefit' => 38080, 'guarantee' => 17000, 'purchases' => 24]],
            'torrejon-de-ardoz' => ['label' => 'Torrejon de Ardoz', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 40, 'benefit' => 38080, 'guarantee' => 13600, 'purchases' => 30]],
            'collado-villalba' => ['label' => 'Collado Villalba', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 25, 'benefit' => 26775, 'guarantee' => 10625, 'purchases' => 17]],
            'dos-hermanas' => ['label' => 'Dos Hermanas', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 18, 'benefit' => 17136, 'guarantee' => 7650, 'purchases' => 11]],
            'badajoz' => ['label' => 'Badajoz', 'manager_key' => 'david-baeza', 'objectives' => ['deliveries' => 15, 'benefit' => 14280, 'guarantee' => 6375, 'purchases' => 9]],
        ],
    ];

    private const EXCLUDED_NORMALIZED_DELEGATIONS = [
        'call fontellas',
        'general',
        'sin zona',
        'sin delegacion',
    ];

    private const NORMALIZED_DELEGATION_ALIASES = [
        'a coruna' => 'A Coruna',
        'san boi' => 'Sant Boi',
        'sant boi' => 'Sant Boi',
        'sant boi de llobregat' => 'Sant Boi',
        'alcala de guadaira' => 'Alcalá de Guadaira',
        'castellon' => 'Castellón',
        'dos hermanas' => 'Dos Hermanas',
        'torrejon' => 'Torrejón de Ardoz',
        'torrejon de ardoz' => 'Torrejón de Ardoz',
        'torrejón' => 'Torrejón de Ardoz',
        'torrejón de ardoz' => 'Torrejón de Ardoz',
        'villalba' => 'Collado Villalba',
        'collado villaba' => 'Collado Villalba',
        'mallorca' => 'Palma',
        'palma' => 'Palma',
        'palma de mallorca' => 'Palma',
        'villareal' => 'Villareal',
        'villarreal' => 'Villareal',
        'villareal almasora' => 'Villareal',
        'villarreal almassora' => 'Villareal',
        'villarreal almasora' => 'Villareal',
        'villareal almassora' => 'Villareal',
        'almassora' => 'Villareal',
        'almasora' => 'Villareal',
        'llica de vall' => 'Llica de Valls',
        'llica' => 'Llica de Valls',
        'llica de vall barcelona' => 'Llica de Valls',
        'lliaa de vall' => 'Llica de Valls',
        'lliaa de valls' => 'Llica de Valls',
        'llica de valls' => 'Llica de Valls',
        'llica de valls barcelona' => 'Llica de Valls',
        'llica de valls bcn' => 'Llica de Valls',
        'malga' => 'Malaga',
        'malaga' => 'Malaga',
    ];

    /**
     * Stable Store Manager delegation identities shared by targets, manager
     * history and the economic roster. The raw names and keys remain audit
     * evidence; this catalogue only provides a canonical lookup identity.
     *
     * @var array<string, array{key: string, label: string, aliases: array<int, string>}>
     */
    private const STORE_MANAGER_DELEGATION_IDENTITIES = [
        'a007r000010uf74qag' => [
            'key' => 'rivas',
            'label' => 'Rivas',
            'aliases' => ['rivas', 'rivas vaciamadrid'],
        ],
        'a00qx00000l8pv7ian' => [
            'key' => 'malaga-ortega',
            'label' => 'Málaga Ortega',
            'aliases' => ['malaga', 'malaga ortega'],
        ],
        'a00qx00000l8gpiiar' => [
            'key' => 'malaga-almacha',
            'label' => 'Málaga Almacha',
            'aliases' => ['malaga centro', 'malaga almacha'],
        ],
        'a00qx00000o8eqqiam' => [
            'key' => 'malaga-santa-barbara',
            'label' => 'Málaga Santa Bárbara',
            'aliases' => ['malaga santa barbara'],
        ],
    ];

    private const AMBIGUOUS_STORE_MANAGER_DELEGATION_NAMES = [
        'malga',
    ];

    private const GOOGLE_REVIEWS_LOCATION_BY_DELEGATION = [
        'a coruna' => 'HR Motor || A Coruña',
        'alcala de guadaira' => 'HR Motor || Alcalá de Guadaíra',
        'alcobendas' => 'HR Motor || Alcobendas',
        'alcoy' => 'HR Motor || Alcoy',
        'alicante' => 'HR Motor || Alicante',
        'badalona' => 'HR Motor || Badalona',
        'badajoz' => 'HR Motor || Badajoz',
        'bilbao' => 'HR Motor || Bilbao',
        'castellon' => 'HR Motor || Castellón',
        'collado villalba' => 'HR Motor || Collado Villalba',
        'dos hermanas' => 'HR Motor || Dos Hermanas',
        'elche' => 'HR MOTOR || Elche',
        'gijon' => 'HR Motor || Gijón',
        'girona' => 'HR Motor || Girona',
        'lleida' => 'HR Motor || Lleida',
        'llica de vall' => 'HR Motor || Lliçà de Vall',
        'llica de valls' => 'HR Motor || Lliçà de Vall',
        'malaga' => 'HR Motor || Málaga',
        'malaga almacha' => 'HR Motor || Málaga Centro',
        'malaga centro' => 'HR Motor || Málaga Centro',
        'malaga ortega' => 'HR Motor || Málaga',
        'malaga santa barbara' => 'HR Motor || Málaga Santa Barbara',
        'manresa' => 'HR Motor Manresa',
        'murcia' => 'HR Motor || Murcia',
        'palma' => 'HR Motor || Palma de Mallorca',
        'pamplona' => 'HR Motor || Pamplona',
        'rivas' => 'HR Motor || Rivas - Vaciamadrid',
        'rivas vaciamadrid' => 'HR Motor || Rivas - Vaciamadrid',
        'san sebastian' => 'HR Motor || San Sebastián',
        'sant boi' => 'HR Motor || Sant Boi de Llobregat',
        'sedavi' => 'HR Motor || Sedaví',
        'sevilla' => 'HR Motor || Sevilla Centro',
        'sevilla centro' => 'HR Motor || Sevilla Centro',
        'torrejon de ardoz' => 'HR Motor || Torrejón de Ardoz',
        'fontellas' => 'HR Motor || Tudela-Fontellas',
        'tudela fontellas' => 'HR Motor || Tudela-Fontellas',
        'valencia' => 'HR Motor || València',
        'paterna' => 'HR Motor || Valencia Paterna',
        'valencia paterna' => 'HR Motor || Valencia Paterna',
        'valladolid' => 'HR Motor || Valladolid',
        'villareal' => 'HR Motor || Villarreal',
        'zaragoza' => 'HR Motor || Zaragoza',
    ];

    private const STORE_MANAGER_REVIEW_EXCEPTIONS = [
        'badajoz' => [
            'effective_from' => '2026-11',
            'code' => 'closed_delegation',
            'technical_statuses' => ['remote_error', 'transport_error'],
            'technical_reason' => 'delegation_closed_review_exception',
            'display_label' => 'No aplicable — delegación cerrada',
            'adjustment' => 0.0,
        ],
    ];

    /**
     * Explicit commercial decisions that affect the economic universe for a
     * bounded period. These are keyed by Salesforce ID deliberately: names
     * and live delegation labels are not stable identifiers for a person.
     */
    private const COMMERCIAL_ECONOMIC_EXCEPTIONS = [
        '005Qx00000L0XPhIAN' => [
            'type' => 'economic_attribution',
            'effective_from' => '2026-11',
            'effective_until' => '2026-11',
            'code' => 'authorized_monthly_economic_attribution',
            'delegation_key' => 'rivas',
            'delegation_name' => 'Rivas',
            'reason' => 'Atribución económica íntegra autorizada a la identidad consolidada de Ernesto Sánchez para noviembre de 2026.',
            'decision_reference' => 'commercial-decision-2026-11-ernesto-sanchez-rivas-economic-attribution',
        ],
        '005Qx00000FZT3JIAX' => [
            'type' => 'economic_attribution',
            'effective_from' => '2026-11',
            'effective_until' => '2026-11',
            'code' => 'authorized_monthly_economic_attribution',
            'delegation_key' => 'malaga-santa-barbara',
            'delegation_name' => 'Málaga Santa Bárbara',
            'reason' => 'Atribución económica mensual autorizada por decisión comercial.',
            'decision_reference' => 'commercial-decision-2026-11-economic-attribution',
        ],
        '005Qx00000CXrufIAD' => [
            'type' => 'eligibility_exclusion',
            'effective_from' => '2026-11',
            'effective_until' => null,
            'code' => 'business_function_exclusion',
            'reason' => 'Formador; no elegible para comisiones comerciales.',
            'decision_reference' => 'commercial-decision-2026-11-trainer-exclusion',
        ],
        '005Qx00000HnPLGIA3' => [
            'type' => 'eligibility_exclusion',
            'effective_from' => '2026-10',
            'effective_until' => null,
            'code' => 'employment_departure_exclusion',
            'reason' => 'Baja laboral confirmada; no elegible para incentivos ni penalizaciones ordinarias.',
            'decision_reference' => 'commercial-decision-2026-10-marian-andrei-turdean-departure',
        ],
        '005Qx00000IRQQfIAP' => [
            'type' => 'eligibility_exclusion',
            'effective_from' => '2026-10',
            'effective_until' => null,
            'code' => 'employment_departure_exclusion',
            'reason' => 'Baja laboral confirmada; cuenta equivalente acreditada de Marian Andrei Turdean.',
            'decision_reference' => 'commercial-decision-2026-10-marian-andrei-turdean-identity-confirmation',
        ],
        '005Qx00000CWerRIAT' => [
            'type' => 'eligibility_exclusion',
            'effective_from' => '2026-11',
            'effective_until' => null,
            'code' => 'employment_departure_exclusion',
            'reason' => 'Baja laboral confirmada; cuenta equivalente acreditada de Omar Pitarch.',
            'decision_reference' => 'commercial-decision-2026-11-omar-pitarch-identity-confirmation',
        ],
        '005Qx00000Ia0K5IAJ' => [
            'type' => 'eligibility_exclusion',
            'effective_from' => '2026-11',
            'effective_until' => null,
            'code' => 'employment_departure_exclusion',
            'reason' => 'Baja laboral confirmada; cuenta equivalente acreditada de Omar Pitarch.',
            'decision_reference' => 'commercial-decision-2026-11-omar-pitarch-identity-confirmation',
        ],
        '005Qx00000IwzFHIAZ' => [
            'type' => 'economic_attribution',
            'effective_from' => '2026-11',
            'effective_until' => '2026-11',
            'code' => 'authorized_monthly_economic_attribution',
            'delegation_key' => 'villarreal',
            'delegation_name' => 'Villarreal',
            'reason' => 'Atribución económica íntegra autorizada a Villarreal para noviembre de 2026.',
            'decision_reference' => 'commercial-decision-2026-11-jimmy-alvarado-villarreal',
        ],
    ];

    /**
     * Explicit, ID-based Salesforce account equivalences. These relations are
     * not inferred from names, profiles or live delegation labels.
     *
     * @var array<string, array{representative_user_id: string, account_ids: array<int, string>, effective_from: string, effective_until: string|null, code: string, reason: string, decision_reference: string}>
     */
    private const COMMERCIAL_ECONOMIC_IDENTITY_EQUIVALENCES = [
        '005Qx00000L0XPhIAN' => [
            'representative_user_id' => '005Qx00000L0XPhIAN',
            'account_ids' => ['005Qx00000L0XPhIAN', '005Qx00000IjVTaIAN'],
            'effective_from' => '2026-11',
            'effective_until' => '2026-11',
            'code' => 'authorized_salesforce_account_equivalence',
            'reason' => 'Cuenta activa y cuenta Comunidad acreditadas como una única identidad económica de Ernesto Sánchez.',
            'decision_reference' => 'commercial-decision-2026-11-ernesto-sanchez-account-equivalence',
        ],
        '005Qx00000IjVTaIAN' => [
            'representative_user_id' => '005Qx00000L0XPhIAN',
            'account_ids' => ['005Qx00000L0XPhIAN', '005Qx00000IjVTaIAN'],
            'effective_from' => '2026-11',
            'effective_until' => '2026-11',
            'code' => 'authorized_salesforce_account_equivalence',
            'reason' => 'Cuenta activa y cuenta Comunidad acreditadas como una única identidad económica de Ernesto Sánchez.',
            'decision_reference' => 'commercial-decision-2026-11-ernesto-sanchez-account-equivalence',
        ],
    ];

    /**
     * Exact Salesforce Opportunity exclusions for authorised economic scopes.
     *
     * The Salesforce ID is the only activation key. The reference name is
     * informational and must never be used to infer an exclusion. This
     * catalogue is deliberately separate from user/delegation exceptions so
     * an operation cannot alter roster membership or physical attribution.
     */
    private const COMMERCIAL_OPPORTUNITY_ECONOMIC_EXCLUSIONS = [
        '006Qx00000cB9q6IAC' => [
            'salesforce_id' => '006Qx00000cB9q6IAC',
            'reference_name' => '0000abc Abarth 595 (pruebas)',
            'type' => 'economic_opportunity_exclusion',
            'code' => 'authorized_test_operation',
            'reason' => 'Operación de pruebas excluida del cálculo económico de noviembre de 2026 por autorización comercial expresa.',
            'decision_reference' => 'commercial-decision-2026-11-authorized-opportunity-exclusion',
            'effective_from' => '2026-11',
            'effective_until' => '2026-11',
            'scopes' => ['commercials', 'delegations', 'area_manager'],
            'activation_status' => 'authorized',
            'traceability' => 'versioned_formula_configuration',
        ],
    ];

    private const TEMPORARY_UNLOCKED_MONTHS_SESSION_KEY = 'commercial_commission_temporarily_unlocked_months';

    private const SHARED_DELEGATION_DELIVERY_GOAL_START = '2026-07-01';

    public function defaults(): array
    {
        return [
            // Explicitly nullable until the company-level target is approved.
            'company_delivery_target' => null,
            'sales' => [
                'solo_delivery_amount' => 60.0,
                'shared_owner_delivery_amount' => 30.0,
                'shared_secondary_delivery_amount' => 30.0,
            ],
            'purchases' => [
                'commission_percent' => 0.018,
            ],
            'stock' => [
                'days_threshold' => 150,
                'amount' => 10.0,
            ],
            'bonus' => [
                'start_after_delivery' => 15,
                'amount_per_delivery' => 30.0,
            ],
            'delivery_brackets' => [
                ['max_deliveries' => 6, 'percent' => 0.0],
                ['max_deliveries' => 11, 'percent' => 0.8],
                ['max_deliveries' => null, 'percent' => 1.0],
            ],
            'penalties' => [
                'guarantee_total_threshold' => 3500.0,
                'guarantee_percent' => 0.10,
                'reviews_low_threshold' => 30.0,
                'reviews_mid_threshold' => 50.0,
                'reviews_low_percent' => 0.50,
                'reviews_mid_percent' => 0.10,
                'financing_percentage_threshold' => 40.0,
                'financing_percent' => 0.10,
            ],
            'financing_product_brackets' => [
                ['min_amount' => 50001.0, 'percent' => 0.09],
                ['min_amount' => 30001.0, 'percent' => 0.08],
                ['min_amount' => 25001.0, 'percent' => 0.07],
                ['min_amount' => 17001.0, 'percent' => 0.06],
                ['min_amount' => 12001.0, 'percent' => 0.05],
                ['min_amount' => 8001.0, 'percent' => 0.04],
                ['min_amount' => 5001.0, 'percent' => 0.03],
                ['min_amount' => 1.0, 'percent' => 0.02],
            ],
            'guarantee_product_brackets' => [
                ['min_amount' => 20401.0, 'percent' => 0.11],
                ['min_amount' => 14401.0, 'percent' => 0.09],
                ['min_amount' => 9601.0, 'percent' => 0.07],
                ['min_amount' => 5401.0, 'percent' => 0.06],
                ['min_amount' => 3501.0, 'percent' => 0.04],
                ['min_amount' => 1.0, 'percent' => 0.03],
            ],
            'delegations' => [
                'goals' => [],
            ],
            'delegation_bonus' => [
                'objective_brackets' => [
                    ['min_percent' => 100.0001, 'percent' => 0.0060],
                    ['min_percent' => 100.0, 'percent' => 0.0050],
                    ['min_percent' => 95.0, 'percent' => 0.0045],
                    ['min_percent' => 90.0, 'percent' => 0.0040],
                    ['min_percent' => 85.0, 'percent' => 0.0035],
                    ['min_percent' => 0.0, 'percent' => 0.0],
                ],
                'profitability_ratio_threshold' => 14.0,
                'profitability_bonus_percent' => 0.10,
                'financed_amount_ratio_threshold' => 40.0,
                'financed_amount_bonus_percent' => 0.10,
            ],
            'area_manager' => [
                'kpi_bases' => [
                    'deliveries' => 150.0,
                    'benefit' => 150.0,
                    'guarantee' => 100.0,
                    'purchases' => 100.0,
                ],
                'zone_keys' => [
                    ['min_percent' => 100.0, 'multiplier' => 1.10],
                    ['min_percent' => 91.0, 'multiplier' => 1.00],
                    ['min_percent' => 85.0, 'multiplier' => 0.90],
                    ['min_percent' => 0.0, 'multiplier' => 0.80],
                ],
                'assignments' => [],
            ],
            'financials' => [
                'financed_percentage_brackets' => [
                    ['min_percent' => 47.0001, 'incentive' => 0.0125],
                    ['min_percent' => 44.1, 'incentive' => 0.0100],
                    ['min_percent' => 42.1, 'incentive' => 0.0075],
                    ['min_percent' => 40.1, 'incentive' => 0.0050],
                    ['min_percent' => 39.1, 'incentive' => 0.0040],
                    ['min_percent' => 38.0, 'incentive' => 0.0020],
                    ['min_percent' => 0.0, 'incentive' => 0.0010],
                ],
                'profitability_brackets' => [
                    ['min_percent' => 16.6, 'incentive' => 0.0075],
                    ['min_percent' => 15.6, 'incentive' => 0.0050],
                    ['min_percent' => 14.5, 'incentive' => 0.0040],
                    ['min_percent' => 14.0, 'incentive' => 0.0020],
                    ['min_percent' => 13.0, 'incentive' => 0.0010],
                    ['min_percent' => 0.0, 'incentive' => 0.0],
                ],
                'guarantee_percentage_brackets' => [
                    ['min_percent' => 7.0, 'incentive' => 0.0050],
                    ['min_percent' => 6.0, 'incentive' => 0.0030],
                    ['min_percent' => 5.0, 'incentive' => 0.0020],
                    ['min_percent' => 0.0, 'incentive' => 0.0],
                ],
                'excluded_interest_rates' => [
                    '3,99%',
                    '4,99%',
                    '5,99%',
                ],
            ],
        ];
    }

    public function resolveSelectedMonth(?string $month): CarbonImmutable
    {
        if (is_string($month) && preg_match('/^\d{4}-\d{2}$/', $month) === 1) {
            return CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();
        }

        return $this->openMonth();
    }

    public function openMonth(): CarbonImmutable
    {
        return CarbonImmutable::now()->startOfMonth();
    }

    public function isEditableMonth(CarbonImmutable|string $month, ?Request $request = null): bool
    {
        $value = $month instanceof CarbonImmutable
            ? $month->format('Y-m')
            : (string) $month;

        if ($value === $this->openMonth()->format('Y-m')) {
            return true;
        }

        if ($request === null) {
            return false;
        }

        return $this->isTemporarilyUnlocked($request, $value);
    }

    public function forMonth(CarbonImmutable|string $month): array
    {
        $selectedMonth = $month instanceof CarbonImmutable
            ? $month->startOfMonth()
            : CarbonImmutable::createFromFormat('!Y-m', (string) $month)->startOfMonth();
        $monthKey = $selectedMonth->format('Y-m');
        $defaults = $this->defaults();
        $defaults['delegations']['goals'] = $this->inheritedDelegationGoals($selectedMonth);
        $defaults['area_manager']['assignments'] = $this->inheritedAreaManagerAssignments($selectedMonth);
        $defaults = $this->withSpecialFinancialResponsibleRules($defaults, $selectedMonth);

        if (! Schema::hasTable('commercial_commission_month_settings')) {
            return $this->withSharedDelegationDeliveryGoals($this->normalizeSettings($defaults), $selectedMonth);
        }

        $stored = CommercialCommissionMonthSetting::query()
            ->where('month', $monthKey)
            ->first();

        if (! is_array($stored?->settings)) {
            return $this->withSharedDelegationDeliveryGoals($this->normalizeSettings($defaults), $selectedMonth);
        }

        return $this->withSharedDelegationDeliveryGoals($this->withSpecialFinancialResponsibleRules(
            $this->normalizeSettings(array_replace_recursive($defaults, $stored->settings)),
            $selectedMonth
        ), $selectedMonth);
    }

    public function saveForMonth(string $month, array $settings): void
    {
        if ($this->usesSharedDelegationDeliveryGoals($month)) {
            unset($settings['delegations']['goals']);
        }

        CommercialCommissionMonthSetting::query()->updateOrCreate(
            ['month' => $month],
            ['settings' => $this->normalizeSettings($settings)]
        );
    }

    /**
     * Persist only the organization sections that were actually changed.
     *
     * The effective monthly configuration contains inherited financials,
     * brackets and KPI settings. Saving that read model back after changing a
     * Store Manager or one Area Manager would turn inherited values into
     * month-local configuration and would also create a settings write for a
     * no-op. Keep this boundary deliberately narrower than saveForMonth().
     * A null argument means "do not touch this section"; an empty array is a
     * valid explicit value for a section that was changed.
     */
    public function saveOrganizationForMonth(
        string $month,
        ?array $assignments = null,
        ?array $legacyGoals = null,
    ): void {
        if (! Schema::hasTable('commercial_commission_month_settings')
            || ($assignments === null && $legacyGoals === null)) {
            return;
        }

        $monthKey = CarbonImmutable::createFromFormat('!Y-m', $month)->format('Y-m');
        $stored = CommercialCommissionMonthSetting::query()
            ->where('month', $monthKey)
            ->first();
        $settings = is_array($stored?->settings) ? $stored->settings : [];
        $changed = false;

        if ($assignments !== null) {
            $normalizedAssignments = $this->normalizeAreaManagerAssignments($assignments);
            if (($settings['area_manager']['assignments'] ?? null) !== $normalizedAssignments) {
                $settings['area_manager']['assignments'] = $normalizedAssignments;
                $changed = true;
            }
        }

        if ($legacyGoals !== null && ! $this->usesSharedDelegationDeliveryGoals($monthKey)) {
            $normalizedGoals = $this->normalizeDelegationGoals($legacyGoals);
            if (($settings['delegations']['goals'] ?? null) !== $normalizedGoals) {
                $settings['delegations']['goals'] = $normalizedGoals;
                $changed = true;
            }
        }

        if (! $changed) {
            return;
        }

        CommercialCommissionMonthSetting::query()->updateOrCreate(
            ['month' => $monthKey],
            ['settings' => $settings],
        );
    }

    public function usesSharedDelegationDeliveryGoals(CarbonImmutable|string $month): bool
    {
        $selectedMonth = $month instanceof CarbonImmutable
            ? $month->startOfMonth()
            : CarbonImmutable::createFromFormat('!Y-m', (string) $month)->startOfMonth();

        return $selectedMonth->greaterThanOrEqualTo(CarbonImmutable::parse(self::SHARED_DELEGATION_DELIVERY_GOAL_START));
    }

    public function availableDelegations(array $settings = []): array
    {
        $delegations = [];

        if (
            Schema::hasTable('salesforce_opportunities')
            && (
                Schema::hasColumn('salesforce_opportunities', 'delivery_store')
                || Schema::hasColumn('salesforce_opportunities', 'owner_delegation')
            )
        ) {
            $storedDelegations = SalesforceOpportunity::query()
                ->get(['delivery_store', 'owner_delegation']);

            foreach ($storedDelegations as $opportunity) {
                $label = $this->deliveryDelegationLabel(
                    $opportunity->delivery_store,
                    $opportunity->owner_delegation
                );

                if (! $this->shouldIncludeDelegationLabel($label)) {
                    continue;
                }

                $delegations[$this->delegationKey($label)] = $label;
            }
        }

        foreach (($settings['delegations']['goals'] ?? []) as $goalKey => $goal) {
            $label = $this->normalizeDelegationLabel($goal['label'] ?? $goalKey);

            if (! $this->shouldIncludeDelegationLabel($label)) {
                continue;
            }

            $delegations[$this->delegationKey($label)] = $label;
        }

        return collect($delegations)
            ->sortBy(fn (string $label) => Str::of($label)->ascii()->lower()->toString())
            ->map(fn (string $label, string $key) => [
                'key' => $key,
                'label' => $label,
            ])
            ->values()
            ->all();
    }

    /**
     * Return the Area Manager catalogue used by configuration and reports.
     *
     * Active ReportUser accounts are selectable without a code change. An
     * inactive account remains visible only when the selected historical
     * settings still reference its stable key, so old assignments remain
     * auditable and cannot be silently replaced by a name match.
     *
     * @return array<int, array{key: string, label: string, active: bool, selectable: bool, source: string, report_user_id: int|null}>
     */
    public function areaManagerDefinitions(?array $settings = null): array
    {
        $hasReportUsers = Schema::hasTable('report_users');
        $definitions = collect(self::AREA_MANAGER_DEFINITIONS)
            ->map(fn (string $label, string $key) => [
                'key' => $key,
                'label' => $label,
                // Legacy keys remain readable for historical calculations. In
                // a current schema they are not selectable identities: new
                // assignments must point to an active ReportUser key.
                'active' => ! $hasReportUsers,
                'selectable' => ! $hasReportUsers,
                'source' => 'legacy',
                'report_user_id' => null,
                'identity_status' => 'legacy_historical',
            ])
            ->keyBy('key');

        $referencedKeys = collect($settings['area_manager']['assignments'] ?? [])
            ->pluck('manager_key')
            ->map(fn (mixed $key): string => trim((string) $key))
            ->filter()
            ->unique()
            ->values();

        if ($hasReportUsers) {
            $hasSalesforceIdentityColumn = Schema::hasColumn('report_users', 'salesforce_user_id');
            $accreditedSalesforceIds = collect();
            if ($hasSalesforceIdentityColumn && Schema::hasTable('salesforce_users')) {
                SalesforceUser::query()
                    ->where('is_active', true)
                    ->get(['salesforce_id'])
                    ->each(function (SalesforceUser $salesforceUser) use ($accreditedSalesforceIds): void {
                        $salesforceId = trim((string) $salesforceUser->salesforce_id);
                        if ($this->validSalesforceUserId($salesforceId)) {
                            $accreditedSalesforceIds->put($salesforceId, true);
                        }
                    });
            }

            $areaManagerRoles = [ReportUser::ROLE_AREA_MANAGER, ReportUser::LEGACY_ROLE_AREA_MANAGER_OWN_AREA];
            $referencedReportUserIds = $referencedKeys
                ->map(fn (string $key): ?int => $this->reportUserIdForAreaManagerKey($key))
                ->filter()
                ->values();
            ReportUser::query()
                ->where(function ($query) use ($areaManagerRoles, $referencedReportUserIds): void {
                    $query->whereIn('role', $areaManagerRoles);
                    if ($referencedReportUserIds->isNotEmpty()) {
                        $query->orWhereIn('id', $referencedReportUserIds->all());
                    }
                })
                ->orderBy('name')
                ->get(array_values(array_filter(['id', 'name', 'role', 'is_active', $hasSalesforceIdentityColumn ? 'salesforce_user_id' : null])))
                ->each(function (ReportUser $user) use ($definitions, $referencedKeys, $areaManagerRoles, $hasSalesforceIdentityColumn, $accreditedSalesforceIds): void {
                    $key = $this->areaManagerKeyForReportUser((int) $user->getKey());
                    $isActive = (bool) $user->is_active;
                    $roleAllowsAssignment = in_array($user->role, $areaManagerRoles, true);
                    $salesforceId = $hasSalesforceIdentityColumn ? trim((string) $user->salesforce_user_id) : '';
                    $identityAccredited = $salesforceId !== '' && $accreditedSalesforceIds->has($salesforceId);

                    if (! $isActive && ! $referencedKeys->contains($key)) {
                        return;
                    }

                    $definitions->put($key, [
                        'key' => $key,
                        'label' => trim((string) $user->name) !== ''
                            ? trim((string) $user->name)
                            : 'Area Manager #'.$user->getKey(),
                        'active' => $isActive,
                        'selectable' => $isActive && $roleAllowsAssignment && $identityAccredited,
                        'source' => 'report_user',
                        'report_user_id' => (int) $user->getKey(),
                        'salesforce_user_id' => $salesforceId !== '' ? $salesforceId : null,
                        'identity_status' => ! $roleAllowsAssignment
                            ? 'historical_role_changed'
                            : ($identityAccredited ? 'accredited' : 'pending_salesforce_identity'),
                    ]);
                });
        }

        // A deleted/legacy record must not be erased merely because its
        // ReportUser row is no longer available. New values are still
        // restricted by the controller's server-side allow-list.
        foreach ($referencedKeys as $key) {
            if ($definitions->has($key)) {
                continue;
            }

            $definitions->put($key, [
                'key' => $key,
                'label' => 'Responsable histórico ('.$key.')',
                'active' => false,
                'selectable' => false,
                'source' => 'historical_unknown',
                'report_user_id' => $this->reportUserIdForAreaManagerKey($key),
                'identity_status' => 'historical_unknown',
            ]);
        }

        return $definitions
            ->sortBy(fn (array $definition): string => Str::of($definition['label'])->ascii()->lower()->toString())
            ->values()
            ->all();
    }

    public function areaManagerKeyForReportUser(int $reportUserId): string
    {
        return 'report-user-'.$reportUserId;
    }

    public function reportUserIdForAreaManagerKey(?string $managerKey): ?int
    {
        $managerKey = trim((string) $managerKey);

        if (preg_match('/^report-user-(\d+)$/D', $managerKey, $matches) !== 1) {
            return null;
        }

        return (int) $matches[1];
    }

    public function availableAreaManagerDelegations(array $settings = []): array
    {
        $delegations = collect($this->availableDelegations($settings))
            ->pluck('label', 'key')
            ->all();

        foreach (($settings['area_manager']['assignments'] ?? []) as $assignmentKey => $assignment) {
            $label = $this->normalizeDelegationLabel($assignment['label'] ?? $assignmentKey);

            if (! $this->shouldIncludeDelegationLabel($label)) {
                continue;
            }

            $delegations[$this->delegationKey($label)] = $label;
        }

        return collect($delegations)
            ->sortBy(fn (string $label) => Str::of($label)->ascii()->lower()->toString())
            ->map(fn (string $label, string $key) => [
                'key' => $key,
                'label' => $label,
            ])
            ->values()
            ->all();
    }

    public function delegationKey(string $value): string
    {
        return Str::of($this->normalizeDelegationLabel($value))
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', '-')
            ->trim('-')
            ->toString();
    }

    /**
     * Resolve a Store Manager delegation without changing the physical or
     * economic meaning of the source field consumed by another report.
     *
     * Salesforce Delegacion__c IDs are authoritative for the four accredited
     * identities. A known name is useful for legacy rows, while an unknown or
     * contradictory identity remains visible to the caller instead of being
     * silently merged.
     *
     * @return array<string, mixed>
     */
    public function storeManagerDelegationIdentity(?string $salesforceId, ?string $delegationName): array
    {
        $originalId = trim((string) $salesforceId);
        $originalName = trim((string) $delegationName);
        $idKey = self::STORE_MANAGER_DELEGATION_IDENTITIES[strtolower($originalId)]['key'] ?? null;
        $nameComparable = $this->storeManagerDelegationComparable($originalName);
        $knownNameKey = $this->storeManagerKnownNameKey($nameComparable);

        if ($nameComparable !== '' && in_array($nameComparable, self::AMBIGUOUS_STORE_MANAGER_DELEGATION_NAMES, true)) {
            if ($idKey !== null) {
                return [
                    'status' => 'matched',
                    'canonical_key' => $idKey,
                    'canonical_label' => $this->storeManagerLabelForKey($idKey),
                    'id_store_key' => $idKey,
                    'name_store_key' => null,
                    'matched_by' => 'salesforce_delegation_id',
                    'reason' => null,
                ];
            }

            return [
                'status' => 'ambiguous',
                'canonical_key' => null,
                'canonical_label' => null,
                'id_store_key' => null,
                'name_store_key' => null,
                'matched_by' => null,
                'reason' => 'La denominación física "'.$originalName.'" es ambigua y no acredita una delegación Store Manager.',
            ];
        }

        if ($idKey !== null && $knownNameKey !== null && $idKey !== $knownNameKey) {
            return [
                'status' => 'contradiction',
                'canonical_key' => null,
                'canonical_label' => null,
                'id_store_key' => $idKey,
                'name_store_key' => $knownNameKey,
                'matched_by' => null,
                'reason' => sprintf(
                    'El ID de delegación "%s" corresponde a "%s", pero el nombre "%s" corresponde a "%s".',
                    $originalId,
                    $idKey,
                    $originalName,
                    $knownNameKey,
                ),
            ];
        }

        if ($idKey !== null) {
            return [
                'status' => 'matched',
                'canonical_key' => $idKey,
                'canonical_label' => $this->storeManagerLabelForKey($idKey),
                'id_store_key' => $idKey,
                'name_store_key' => $knownNameKey,
                'matched_by' => 'salesforce_delegation_id',
                'reason' => null,
            ];
        }

        if ($knownNameKey !== null) {
            return [
                'status' => 'matched',
                'canonical_key' => $knownNameKey,
                'canonical_label' => $this->storeManagerLabelForKey($knownNameKey),
                'id_store_key' => null,
                'name_store_key' => $knownNameKey,
                'matched_by' => 'delegation_name',
                'reason' => null,
            ];
        }

        if ($nameComparable === '') {
            return [
                'status' => 'missing',
                'canonical_key' => null,
                'canonical_label' => null,
                'id_store_key' => null,
                'name_store_key' => null,
                'matched_by' => null,
                'reason' => 'No hay una denominación de delegación verificable.',
            ];
        }

        $fallbackKey = $this->delegationKey($originalName);

        return [
            'status' => $fallbackKey === '' ? 'unknown' : 'matched',
            'canonical_key' => $fallbackKey !== '' ? $fallbackKey : null,
            'canonical_label' => $fallbackKey !== '' ? $this->normalizeDelegationLabel($originalName) : null,
            'id_store_key' => null,
            // Keep this null: the physical resolver distinguishes an
            // accredited alias from an arbitrary historical name and may
            // require the caller's authorized target list for the latter.
            'name_store_key' => null,
            'matched_by' => $fallbackKey !== '' ? 'delegation_name_fallback' : null,
            'reason' => $fallbackKey === '' ? 'No se pudo normalizar la denominación de delegación.' : null,
        ];
    }

    /**
     * Return the canonical key for the Store Manager context. The optional
     * fallback is used only for old local rows whose display name is absent;
     * it never rewrites the stored evidence.
     */
    public function canonicalStoreManagerDelegationKey(
        ?string $salesforceId,
        ?string $delegationName,
        ?string $fallbackKey = null,
    ): ?string {
        $identity = $this->storeManagerDelegationIdentity($salesforceId, $delegationName);
        if (($identity['status'] ?? null) === 'matched') {
            return filled($identity['canonical_key'] ?? null) ? (string) $identity['canonical_key'] : null;
        }

        $fallback = trim((string) $fallbackKey);
        if ($fallback === '') {
            return null;
        }

        $fallbackIdentity = $this->storeManagerDelegationIdentity(null, $fallback);

        return ($fallbackIdentity['status'] ?? null) === 'matched'
            ? (string) ($fallbackIdentity['canonical_key'] ?? '') ?: null
            : null;
    }

    /**
     * Provide the batch query values needed to read historical aliases for a
     * canonical Store Manager identity.
     *
     * @return array{keys: array<int, string>, salesforce_ids: array<int, string>}
     */
    public function storeManagerDelegationLookup(string $canonicalKey): array
    {
        $key = trim($canonicalKey);
        $keys = [$key];
        $salesforceIds = [];

        foreach (self::STORE_MANAGER_DELEGATION_IDENTITIES as $salesforceId => $identity) {
            if ($identity['key'] !== $key) {
                continue;
            }

            $salesforceIds[] = $salesforceId;
            $keys = [
                ...$keys,
                ...array_map(fn (string $alias): string => $this->delegationKey($alias), $identity['aliases']),
            ];
        }

        return [
            'keys' => array_values(array_unique(array_filter($keys))),
            'salesforce_ids' => array_values(array_unique($salesforceIds)),
        ];
    }

    private function storeManagerDelegationComparable(string $value): string
    {
        $value = preg_replace('/[_\/\\-]+/u', ' ', trim($value)) ?? trim($value);
        $value = preg_replace('/^hr\s*motor\s+/iu', '', $value) ?? $value;

        return $this->normalizedDelegationComparable($value);
    }

    private function storeManagerKnownNameKey(string $comparable): ?string
    {
        foreach (self::STORE_MANAGER_DELEGATION_IDENTITIES as $identity) {
            foreach ($identity['aliases'] as $alias) {
                if ($this->storeManagerDelegationComparable($alias) === $comparable) {
                    return $identity['key'];
                }
            }
        }

        return null;
    }

    private function storeManagerLabelForKey(string $key): ?string
    {
        foreach (self::STORE_MANAGER_DELEGATION_IDENTITIES as $identity) {
            if ($identity['key'] === $key) {
                return $identity['label'];
            }
        }

        return $key !== '' ? $key : null;
    }

    public function shouldIncludeDelegationLabel(?string $value): bool
    {
        $label = $this->normalizeDelegationLabel($value);

        if ($label === '') {
            return false;
        }

        $normalized = Str::of($label)
            ->ascii()
            ->lower()
            ->replaceMatches('/\s+/', ' ')
            ->trim()
            ->toString();

        if (in_array($normalized, self::EXCLUDED_NORMALIZED_DELEGATIONS, true)) {
            return false;
        }

        return ! str_ends_with($normalized, ' general');
    }

    public function deliveryDelegationLabel(?string $deliveryStore, ?string $ownerDelegation = null): string
    {
        $deliveryStoreLabel = $this->normalizeDelegationLabel($deliveryStore);

        if ($deliveryStoreLabel !== '') {
            return $deliveryStoreLabel;
        }

        return $this->normalizeDelegationLabel($ownerDelegation);
    }

    public function googleReviewsLocationForDelegation(string $delegationLabel): ?string
    {
        $normalized = $this->normalizedDelegationComparable(
            $this->normalizeDelegationLabel($delegationLabel)
        );

        return self::GOOGLE_REVIEWS_LOCATION_BY_DELEGATION[$normalized] ?? null;
    }

    public function storeManagerReviewExceptionFor(
        string $delegationLabel,
        CarbonImmutable|string $month,
        ?string $technicalStatus,
    ): ?array {
        $selectedMonth = $month instanceof CarbonImmutable
            ? $month->startOfMonth()
            : CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();
        $key = $this->normalizedDelegationComparable($this->normalizeDelegationLabel($delegationLabel));
        $exception = self::STORE_MANAGER_REVIEW_EXCEPTIONS[$key] ?? null;

        if ($exception === null
            || $selectedMonth->format('Y-m') < (string) $exception['effective_from']
            || ! in_array($technicalStatus, $exception['technical_statuses'], true)) {
            return null;
        }

        return [
            ...$exception,
            'delegation_key' => $this->delegationKey($delegationLabel),
            'month' => $selectedMonth->format('Y-m'),
        ];
    }

    /**
     * Return a centrally configured, ID-based economic exception for a month.
     * The returned payload is diagnostic-safe and contains no credentials or
     * mutable evidence. A null result means the normal economic rules apply.
     *
     * @return array<string, mixed>|null
     */
    public function commercialEconomicExceptionFor(
        string $salesforceUserId,
        CarbonImmutable|string $month,
    ): ?array {
        $selectedMonth = $month instanceof CarbonImmutable
            ? $month->startOfMonth()
            : CarbonImmutable::createFromFormat('!Y-m', (string) $month)->startOfMonth();
        $userId = trim($salesforceUserId);
        $identity = $this->commercialEconomicIdentityFor($userId, $selectedMonth);
        $representativeId = (string) ($identity['representative_user_id'] ?? $userId);
        $exception = self::COMMERCIAL_ECONOMIC_EXCEPTIONS[$userId]
            ?? self::COMMERCIAL_ECONOMIC_EXCEPTIONS[$representativeId]
            ?? null;

        if ($exception === null) {
            return null;
        }

        // A pending operator decision is configuration metadata only. It must
        // never become an active economic exclusion without a confirmed
        // effective period.
        if (blank($exception['effective_from'] ?? null)
            || ($exception['activation_status'] ?? null) === 'pending_period_confirmation') {
            return null;
        }

        $monthKey = $selectedMonth->format('Y-m');
        $effectiveFrom = (string) ($exception['effective_from'] ?? '0000-00');
        $effectiveUntil = $exception['effective_until'] ?? null;
        if ($monthKey < $effectiveFrom
            || ($effectiveUntil !== null && $monthKey > (string) $effectiveUntil)) {
            return null;
        }

        return [
            ...$exception,
            'salesforce_user_id' => $userId,
            'economic_identity_representative_id' => $representativeId,
            'economic_identity_account_ids' => $this->commercialEconomicIdentityAccountIds($userId, $selectedMonth),
            'month' => $monthKey,
        ];
    }

    /**
     * Return every active, ID-based economic exception for a period. Keeping
     * this catalogue in the formula service lets closure validation enforce
     * the same fail-closed contract as the dashboard.
     *
     * @return array<string, array<string, mixed>>
     */
    public function commercialEconomicExceptionsForMonth(CarbonImmutable|string $month): array
    {
        return collect(array_keys(self::COMMERCIAL_ECONOMIC_EXCEPTIONS))
            ->mapWithKeys(function (string $userId) use ($month): array {
                $exception = $this->commercialEconomicExceptionFor($userId, $month);

                return $exception === null ? [] : [$userId => $exception];
            })
            ->all();
    }

    /**
     * Resolve an exact, period-bounded Opportunity exclusion for one economic
     * scope. Names and partial IDs intentionally never participate in this
     * decision.
     *
     * @return array<string, mixed>|null
     */
    public function commercialOpportunityExclusionFor(
        string $salesforceOpportunityId,
        CarbonImmutable|string $month,
        string $scope,
    ): ?array {
        $selectedMonth = $month instanceof CarbonImmutable
            ? $month->startOfMonth()
            : CarbonImmutable::createFromFormat('!Y-m', (string) $month)->startOfMonth();
        $opportunityId = trim($salesforceOpportunityId);
        $exclusion = self::COMMERCIAL_OPPORTUNITY_ECONOMIC_EXCLUSIONS[$opportunityId] ?? null;

        if ($exclusion === null
            || ($exclusion['activation_status'] ?? null) !== 'authorized'
            || ! in_array($scope, $exclusion['scopes'] ?? [], true)) {
            return null;
        }

        $monthKey = $selectedMonth->format('Y-m');
        $effectiveFrom = (string) ($exclusion['effective_from'] ?? '0000-00');
        $effectiveUntil = $exclusion['effective_until'] ?? null;
        if ($monthKey < $effectiveFrom
            || ($effectiveUntil !== null && $monthKey > (string) $effectiveUntil)) {
            return null;
        }

        return [
            ...$exclusion,
            'salesforce_id' => $opportunityId,
            'scope' => $scope,
            'month' => $monthKey,
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function commercialOpportunityExclusionsForMonth(
        CarbonImmutable|string $month,
        string $scope,
    ): array {
        return collect(array_keys(self::COMMERCIAL_OPPORTUNITY_ECONOMIC_EXCLUSIONS))
            ->mapWithKeys(function (string $opportunityId) use ($month, $scope): array {
                $exclusion = $this->commercialOpportunityExclusionFor($opportunityId, $month, $scope);

                return $exclusion === null ? [] : [$opportunityId => $exclusion];
            })
            ->all();
    }

    /** @return array<int, string> */
    public function commercialOpportunityExclusionIdsForMonth(
        CarbonImmutable|string $month,
        string $scope,
    ): array {
        return array_keys($this->commercialOpportunityExclusionsForMonth($month, $scope));
    }

    /**
     * A prior formula version remains valid only when this release's
     * period-bounded economic exclusion cannot affect the candidate.
     * Unknown versions remain fail-closed.
     */
    public function isEconomicFormulaVersionCompatibleForMonth(
        string $candidateVersion,
        CarbonImmutable|string $month,
        string $scope,
    ): bool {
        $candidateVersion = trim($candidateVersion);

        if ($candidateVersion === self::VERSION) {
            return true;
        }

        if ($candidateVersion !== self::PREVIOUS_VERSION) {
            return false;
        }

        if (! in_array($scope, self::ECONOMIC_OPPORTUNITY_EXCLUSION_SCOPES, true)) {
            return true;
        }

        return $this->commercialOpportunityExclusionsForMonth($month, $scope) === [];
    }

    /**
     * Resolve an explicitly authorised Salesforce account equivalence for a
     * bounded period. The representative ID is used as the sole economic key;
     * raw account IDs remain available in the returned audit payload.
     *
     * @return array<string, mixed>|null
     */
    public function commercialEconomicIdentityFor(
        string $salesforceUserId,
        CarbonImmutable|string $month,
    ): ?array {
        $selectedMonth = $month instanceof CarbonImmutable
            ? $month->startOfMonth()
            : CarbonImmutable::createFromFormat('!Y-m', (string) $month)->startOfMonth();
        $userId = trim($salesforceUserId);
        $identity = self::COMMERCIAL_ECONOMIC_IDENTITY_EQUIVALENCES[$userId] ?? null;

        if ($identity === null) {
            return null;
        }

        $monthKey = $selectedMonth->format('Y-m');
        if ($monthKey < (string) $identity['effective_from']
            || ($identity['effective_until'] !== null && $monthKey > (string) $identity['effective_until'])) {
            return null;
        }

        return [
            ...$identity,
            'salesforce_user_id' => $userId,
            'month' => $monthKey,
        ];
    }

    /**
     * Return the representative economic ID for a period. No name-based
     * fallback is allowed here.
     */
    public function commercialEconomicIdentityId(string $salesforceUserId, CarbonImmutable|string $month): string
    {
        $identity = $this->commercialEconomicIdentityFor($salesforceUserId, $month);

        return (string) ($identity['representative_user_id'] ?? trim($salesforceUserId));
    }

    /** @return array<int, string> */
    public function commercialEconomicIdentityAccountIds(string $salesforceUserId, CarbonImmutable|string $month): array
    {
        $identity = $this->commercialEconomicIdentityFor($salesforceUserId, $month);

        return array_values(array_unique(array_map(
            'strval',
            $identity['account_ids'] ?? [trim($salesforceUserId)],
        )));
    }

    /** @return array<int, string> */
    public function commercialEconomicIdentityAccountIdsForMonth(CarbonImmutable|string $month): array
    {
        return collect(array_keys(self::COMMERCIAL_ECONOMIC_IDENTITY_EQUIVALENCES))
            ->flatMap(fn (string $salesforceUserId): array => $this->commercialEconomicIdentityFor($salesforceUserId, $month)['account_ids'] ?? [])
            ->map(fn (mixed $salesforceUserId): string => trim((string) $salesforceUserId))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function canonicalEconomicDelegationKey(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return $this->canonicalStoreManagerDelegationKey(null, $value)
            ?? $this->delegationKey($value);
    }

    /**
     * Pending candidates are exposed for read-only diagnostics and operator
     * follow-up, but are deliberately excluded from the active method above.
     *
     * @return array<string, array<string, mixed>>
     */
    public function pendingCommercialEconomicExceptionCandidates(): array
    {
        return collect(self::COMMERCIAL_ECONOMIC_EXCEPTIONS)
            ->filter(fn (array $exception): bool => ($exception['activation_status'] ?? null) === 'pending_period_confirmation')
            ->map(fn (array $exception, string $userId): array => [
                ...$exception,
                'salesforce_user_id' => $userId,
            ])
            ->all();
    }

    public function normalizeDelegationLabel(mixed $value): string
    {
        $label = trim((string) $value);

        if ($label === '') {
            return '';
        }

        $label = preg_replace('/[_\/\\\\-]+/u', ' ', $label) ?? $label;
        $label = preg_replace('/\s+/u', ' ', $label) ?? $label;
        $label = preg_replace('/^hr\s*motor\s+/iu', '', $label) ?? $label;
        $label = trim(preg_replace('/\s+/u', ' ', $label) ?? $label);

        if ($label === '') {
            return '';
        }

        $comparable = $this->normalizedDelegationComparable($label);

        if (in_array($comparable, self::EXCLUDED_NORMALIZED_DELEGATIONS, true)) {
            return '';
        }

        if (array_key_exists($comparable, self::NORMALIZED_DELEGATION_ALIASES)) {
            return self::NORMALIZED_DELEGATION_ALIASES[$comparable];
        }

        if (Str::upper($label) === $label) {
            return Str::of(Str::lower($label))
                ->headline()
                ->trim()
                ->toString();
        }

        return $label;
    }

    private function normalizedDelegationComparable(string $value): string
    {
        return Str::of($value)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', ' ')
            ->replaceMatches('/\s+/', ' ')
            ->trim()
            ->toString();
    }

    private function normalizeSettings(array $settings): array
    {
        $target = $settings['company_delivery_target'] ?? null;
        $settings['company_delivery_target'] = filter_var(
            $target,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        ) ?: null;

        $settings['delegations']['goals'] = $this->normalizeDelegationGoals(
            $settings['delegations']['goals'] ?? []
        );

        $settings['area_manager']['kpi_bases'] = [
            'deliveries' => max(0, (float) ($settings['area_manager']['kpi_bases']['deliveries'] ?? 150)),
            'benefit' => max(0, (float) ($settings['area_manager']['kpi_bases']['benefit'] ?? 150)),
            'guarantee' => max(0, (float) ($settings['area_manager']['kpi_bases']['guarantee'] ?? 100)),
            'purchases' => max(0, (float) ($settings['area_manager']['kpi_bases']['purchases'] ?? 100)),
        ];

        $settings['area_manager']['zone_keys'] = collect($settings['area_manager']['zone_keys'] ?? [])
            ->map(fn (array $bracket) => [
                'min_percent' => max(0, (float) ($bracket['min_percent'] ?? 0)),
                'multiplier' => max(0, (float) ($bracket['multiplier'] ?? 0)),
            ])
            ->sortByDesc('min_percent')
            ->values()
            ->all();

        $settings['area_manager']['assignments'] = $this->normalizeAreaManagerAssignments(
            $settings['area_manager']['assignments'] ?? []
        );

        $financialDefaults = $this->defaults()['financials'];
        $settings['financials']['financed_percentage_brackets'] = $this->normalizeFinancialBrackets(
            $settings['financials']['financed_percentage_brackets'] ?? [],
            $financialDefaults['financed_percentage_brackets']
        );
        $settings['financials']['profitability_brackets'] = $this->normalizeFinancialBrackets(
            $settings['financials']['profitability_brackets'] ?? [],
            $financialDefaults['profitability_brackets']
        );
        $settings['financials']['guarantee_percentage_brackets'] = $this->normalizeFinancialBrackets(
            $settings['financials']['guarantee_percentage_brackets'] ?? [],
            $financialDefaults['guarantee_percentage_brackets']
        );
        $settings['financials']['excluded_interest_rates'] = collect($settings['financials']['excluded_interest_rates'] ?? [])
            ->map(fn (mixed $value) => trim((string) $value))
            ->filter()
            ->values()
            ->all();
        unset(
            $settings['financials']['special_zone_net_commission_percentages'],
            $settings['financials']['special_user_net_commission_percentages']
        );

        return $settings;
    }

    /** @param array<string, mixed> $goals */
    private function normalizeDelegationGoals(array $goals): array
    {
        $normalized = [];

        foreach ($goals as $goalKey => $goal) {
            if (! is_array($goal)) {
                continue;
            }

            $label = $this->normalizeDelegationLabel($goal['label'] ?? $goalKey);
            $key = $this->delegationKey($label);

            if ($key === '' || ! $this->shouldIncludeDelegationLabel($label)) {
                continue;
            }

            $candidate = [
                'label' => $label,
                'target_deliveries' => array_key_exists('target_deliveries', $goal)
                    && $goal['target_deliveries'] !== null
                    && $goal['target_deliveries'] !== ''
                    ? max(0, (int) $goal['target_deliveries'])
                    : null,
            ];

            if (! array_key_exists($key, $normalized) || $candidate['target_deliveries'] > 0) {
                $normalized[$key] = $candidate;
            }
        }

        return $normalized;
    }

    /** @param array<string, mixed> $assignments */
    private function normalizeAreaManagerAssignments(array $assignments): array
    {
        $normalized = [];

        foreach ($assignments as $assignmentKey => $assignment) {
            if (! is_array($assignment)) {
                continue;
            }

            $label = $this->normalizeDelegationLabel($assignment['label'] ?? $assignmentKey);
            $key = $this->delegationKey($label);

            if ($key === '' || ! $this->shouldIncludeDelegationLabel($label)) {
                continue;
            }

            $candidate = [
                'label' => $label,
                'manager_key' => (string) ($assignment['manager_key'] ?? ''),
                'active' => (bool) ($assignment['active'] ?? true),
                'objectives' => [
                    'deliveries' => $this->nullableNonNegativeFloat($assignment['objectives'] ?? [], 'deliveries'),
                    'benefit' => $this->nullableNonNegativeFloat($assignment['objectives'] ?? [], 'benefit'),
                    'guarantee' => $this->nullableNonNegativeFloat($assignment['objectives'] ?? [], 'guarantee'),
                    'purchases' => $this->nullableNonNegativeFloat($assignment['objectives'] ?? [], 'purchases'),
                ],
            ];

            // Accents and case must not create a second delegation assignment.
            // Do not merge Area Manager identities: manager_key remains the
            // stable economic key and name similarity is never a relation.
            if (
                ! array_key_exists($key, $normalized)
                || $this->areaManagerAssignmentObjectiveTotal($candidate) >= $this->areaManagerAssignmentObjectiveTotal($normalized[$key])
            ) {
                $normalized[$key] = $candidate;
            }
        }

        return collect($normalized)
            ->sortBy(fn (array $assignment): string => $assignment['label'])
            ->all();
    }

    private function withSharedDelegationDeliveryGoals(array $settings, CarbonImmutable $month): array
    {
        if (! $this->usesSharedDelegationDeliveryGoals($month)) {
            return $settings;
        }

        $settings['delegations']['goals'] = collect($settings['area_manager']['assignments'] ?? [])
            ->mapWithKeys(function (array $assignment, string $key): array {
                $label = $this->normalizeDelegationLabel($assignment['label'] ?? $key);
                $delegationKey = $this->delegationKey($label);

                if ($delegationKey === '' || ! $this->shouldIncludeDelegationLabel($label)) {
                    return [];
                }

                return [$delegationKey => [
                    'label' => $label,
                    'target_deliveries' => data_get($assignment, 'objectives.deliveries') === null
                        ? null
                        : $this->preserveNumericTarget(data_get($assignment, 'objectives.deliveries')),
                ]];
            })
            ->sortBy('label')
            ->all();

        return $settings;
    }

    private function preserveNumericTarget(mixed $value): int|float|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        $number = max(0, (float) $value);

        return fmod($number, 1.0) === 0.0 ? (int) $number : $number;
    }

    private function withSpecialFinancialResponsibleRules(array $settings, CarbonImmutable $month): array
    {
        $rules = collect(config('commercial_commissions.financial_special_responsible_net_commission_percentages', []))
            ->mapWithKeys(function (mixed $rule, mixed $responsibleKey) use ($month): array {
                $key = trim((string) $responsibleKey);
                $effectiveFrom = trim((string) data_get($rule, 'effective_from'));

                if ($key === '' || $effectiveFrom === '' || $month->lessThan(CarbonImmutable::parse($effectiveFrom)->startOfMonth())) {
                    return [];
                }

                return [$key => [
                    'label' => trim((string) data_get($rule, 'label')),
                    'zone_name' => trim((string) data_get($rule, 'zone_name')),
                    'percent' => max(0, min(1, (float) data_get($rule, 'percent', 0))),
                ]];
            })
            ->filter(fn (array $rule): bool => $rule['percent'] > 0 && $rule['zone_name'] !== '')
            ->all();

        unset(
            $settings['financials']['special_zone_net_commission_percentages'],
            $settings['financials']['special_user_net_commission_percentages']
        );
        $settings['financials']['special_responsible_net_commission_percentages'] = $rules;

        return $settings;
    }

    private function areaManagerAssignmentObjectiveTotal(array $assignment): float
    {
        return (float) collect($assignment['objectives'] ?? [])->sum(
            fn (mixed $objective): float => max(0, (float) $objective)
        );
    }

    /** @param array<string, mixed> $objectives */
    private function nullableNonNegativeFloat(array $objectives, string $key): ?float
    {
        if (! array_key_exists($key, $objectives)
            || $objectives[$key] === null
            || $objectives[$key] === '') {
            return null;
        }

        return max(0, (float) $objectives[$key]);
    }

    public function canTemporarilyUnlockMonth(CarbonImmutable|string $month): bool
    {
        $selectedMonth = $month instanceof CarbonImmutable
            ? $month->startOfMonth()
            : CarbonImmutable::createFromFormat('!Y-m', (string) $month)->startOfMonth();

        return $selectedMonth->lessThan($this->openMonth()->startOfMonth());
    }

    public function unlockMonth(Request $request, CarbonImmutable|string $month): bool
    {
        $value = $month instanceof CarbonImmutable
            ? $month->format('Y-m')
            : (string) $month;

        if (! $this->canTemporarilyUnlockMonth($value)) {
            return false;
        }

        $months = collect($request->session()->get(self::TEMPORARY_UNLOCKED_MONTHS_SESSION_KEY, []))
            ->push($value)
            ->filter(fn (mixed $item) => is_string($item) && preg_match('/^\d{4}-\d{2}$/', $item) === 1)
            ->unique()
            ->values()
            ->all();

        $request->session()->put(self::TEMPORARY_UNLOCKED_MONTHS_SESSION_KEY, $months);

        return true;
    }

    public function closeMonth(Request $request, CarbonImmutable|string $month): void
    {
        $value = $month instanceof CarbonImmutable
            ? $month->format('Y-m')
            : (string) $month;

        $months = collect($request->session()->get(self::TEMPORARY_UNLOCKED_MONTHS_SESSION_KEY, []))
            ->reject(fn (mixed $item) => (string) $item === $value)
            ->values()
            ->all();

        if ($months === []) {
            $request->session()->forget(self::TEMPORARY_UNLOCKED_MONTHS_SESSION_KEY);

            return;
        }

        $request->session()->put(self::TEMPORARY_UNLOCKED_MONTHS_SESSION_KEY, $months);
    }

    public function isTemporarilyUnlocked(Request $request, CarbonImmutable|string $month): bool
    {
        $value = $month instanceof CarbonImmutable
            ? $month->format('Y-m')
            : (string) $month;

        return collect($request->session()->get(self::TEMPORARY_UNLOCKED_MONTHS_SESSION_KEY, []))
            ->contains(fn (mixed $item) => (string) $item === $value);
    }

    private function inheritedDelegationGoals(CarbonImmutable $selectedMonth): array
    {
        if (! Schema::hasTable('commercial_commission_month_settings')) {
            return [];
        }

        $cursor = $selectedMonth->subMonthNoOverflow()->startOfMonth();
        $oldestMonth = CarbonImmutable::parse('2020-01-01')->startOfMonth();

        while ($cursor->greaterThanOrEqualTo($oldestMonth)) {
            $stored = CommercialCommissionMonthSetting::query()
                ->where('month', $cursor->format('Y-m'))
                ->first();

            if (is_array($stored?->settings) && ! empty($stored->settings['delegations']['goals'])) {
                return $this->normalizeSettings([
                    'delegations' => [
                        'goals' => $stored->settings['delegations']['goals'],
                    ],
                ])['delegations']['goals'] ?? [];
            }

            $cursor = $cursor->subMonthNoOverflow()->startOfMonth();
        }

        return [];
    }

    private function inheritedAreaManagerAssignments(CarbonImmutable $selectedMonth): array
    {
        if (Schema::hasTable('commercial_commission_month_settings')) {
            $cursor = $selectedMonth->subMonthNoOverflow()->startOfMonth();
            $oldestMonth = CarbonImmutable::parse('2020-01-01')->startOfMonth();

            while ($cursor->greaterThanOrEqualTo($oldestMonth)) {
                $stored = CommercialCommissionMonthSetting::query()
                    ->where('month', $cursor->format('Y-m'))
                    ->first();

                if (is_array($stored?->settings) && ! empty($stored->settings['area_manager']['assignments'])) {
                    return $this->normalizeSettings([
                        'area_manager' => [
                            'assignments' => $stored->settings['area_manager']['assignments'],
                        ],
                    ])['area_manager']['assignments'] ?? [];
                }

                $cursor = $cursor->subMonthNoOverflow()->startOfMonth();
            }
        }

        $cursor = $selectedMonth->startOfMonth();
        $oldestMonth = CarbonImmutable::parse('2020-01-01')->startOfMonth();

        while ($cursor->greaterThanOrEqualTo($oldestMonth)) {
            $bootstrap = self::AREA_MANAGER_BOOTSTRAP_ASSIGNMENTS[$cursor->format('Y-m')] ?? null;

            if (is_array($bootstrap) && $bootstrap !== []) {
                return $this->normalizeSettings([
                    'area_manager' => [
                        'assignments' => $bootstrap,
                    ],
                ])['area_manager']['assignments'] ?? [];
            }

            $cursor = $cursor->subMonthNoOverflow()->startOfMonth();
        }

        return [];
    }

    private function normalizeFinancialBrackets(array $brackets, array $defaults): array
    {
        $normalized = collect($brackets)
            ->map(fn (array $row) => [
                'min_percent' => max(0, (float) ($row['min_percent'] ?? 0)),
                'incentive' => max(0, (float) ($row['incentive'] ?? 0)),
            ])
            ->sortByDesc('min_percent')
            ->values()
            ->all();

        // Preserve the newly confirmed 13%-13.99% profitability band in
        // configurations saved before the band existed.
        if (
            collect($defaults)->contains(fn (array $row): bool => (float) ($row['min_percent'] ?? -1) === 13.0)
            && ! collect($normalized)->contains(fn (array $row): bool => (float) ($row['min_percent'] ?? -1) === 13.0)
        ) {
            $normalized[] = ['min_percent' => 13.0, 'incentive' => 0.0010];
            $normalized = collect($normalized)->sortByDesc('min_percent')->values()->all();
        }

        return $normalized === [] ? $defaults : $normalized;
    }

    private function validSalesforceUserId(string $value): bool
    {
        return str_starts_with($value, '005')
            && preg_match('/^[a-zA-Z0-9]{15}(?:[a-zA-Z0-9]{3})?$/', $value) === 1;
    }
}
