<?php

namespace Database\Seeders;

use App\Enums\BayKind;
use App\Enums\CustomerType;
use App\Enums\PartUnit;
use App\Inventory\StockLedger;
use App\Models\Bay;
use App\Models\Customer;
use App\Models\Part;
use App\Models\Service;
use App\Models\StockMovement;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Support\LicensePlate;
use App\Support\Money;
use App\Support\Quantity;
use App\Tenancy\CurrentWorkshop;

/**
 * Fills a workshop with enough to try every screen: a catalog with stock,
 * customers with vehicles and two bays. Every row is matched by its natural key,
 * so seeding again adds nothing.
 */
final class DemoWorkshop
{
    public function __construct(
        private readonly CurrentWorkshop $tenant,
        private readonly StockLedger $stock,
    ) {}

    public function seed(Workshop $workshop): void
    {
        $this->tenant->runAs($workshop, function (): void {
            $this->services();
            $this->parts();
            $this->customers();
            $this->bays();
        });
    }

    private function services(): void
    {
        $services = [
            ['Troca de óleo e filtro', 9000, 30, 90, 5_000, 6, 10_000],
            ['Alinhamento e balanceamento', 12000, 45, 30, 1_000, null, null],
            ['Revisão dos freios', 18000, 90, 90, 5_000, 12, 20_000],
            ['Diagnóstico eletrônico', 15000, 60, null, null, null, null],
        ];

        foreach ($services as [$name, $price, $minutes, $warrantyDays, $warrantyKm, $revisionMonths, $revisionKm]) {
            Service::query()->firstOrCreate(['name' => $name], [
                'price' => Money::fromCents($price),
                'standard_minutes' => $minutes,
                'warranty_days' => $warrantyDays,
                'warranty_km' => $warrantyKm,
                'revision_months' => $revisionMonths,
                'revision_km' => $revisionKm,
            ]);
        }
    }

    private function parts(): void
    {
        $parts = [
            ['OL-5W30', 'Óleo sintético 5W30', PartUnit::Litre, 3200, 5500, '8', '40'],
            ['FO-001', 'Filtro de óleo', PartUnit::Piece, 1800, 3900, '5', '12'],
            ['PF-DIANT', 'Pastilha de freio dianteira', PartUnit::Set, 9500, 18900, '2', '3'],
            ['LP-H4', 'Lâmpada H4', PartUnit::Piece, 1200, 2900, '4', '10'],
        ];

        foreach ($parts as [$sku, $name, $unit, $cost, $price, $minimum, $initial]) {
            $part = Part::query()->firstOrCreate(['sku' => $sku], [
                'name' => $name,
                'unit' => $unit,
                'cost' => Money::fromCents($cost),
                'price' => Money::fromCents($price),
                'minimum_stock' => $minimum,
            ]);

            // The opening stock goes in through the ledger, once: a part that already moved is left alone.
            if (! StockMovement::query()->where('part_id', $part->id)->exists()) {
                $this->stock->receive($part, Quantity::fromDecimal($initial), Money::fromCents($cost), 'Estoque inicial da demonstração');
            }
        }
    }

    private function customers(): void
    {
        $customers = [
            ['Ana Souza', CustomerType::Individual, '11988887777', 'ana.souza@example.com', [['ABC1D23', 'Volkswagen', 'Gol', 2018, 'Prata', 84_500]]],
            ['Bruno Lima', CustomerType::Individual, '11977776666', null, [['BRA2E19', 'Fiat', 'Argo', 2021, 'Branco', 32_100]]],
            ['Transportes Rápido Ltda', CustomerType::Company, '1133334444', 'frota@example.com', [
                ['FRT3A45', 'Fiat', 'Fiorino', 2020, 'Branco', 121_000],
                ['FRT4B56', 'Renault', 'Master', 2019, 'Branco', 187_300],
            ]],
        ];

        foreach ($customers as [$name, $type, $phone, $email, $vehicles]) {
            $customer = Customer::query()->firstOrCreate(['name' => $name], ['type' => $type, 'phone' => $phone, 'email' => $email]);

            foreach ($vehicles as [$plate, $brand, $model, $year, $color, $mileage]) {
                if (Vehicle::query()->where('plate_key', LicensePlate::fromString($plate)->toMercosul()->value)->exists()) {
                    continue;
                }

                $vehicle = new Vehicle(['brand' => $brand, 'model' => $model, 'model_year' => $year, 'color' => $color]);
                $vehicle->customer_id = $customer->id;
                $vehicle->setPlate($plate);
                $vehicle->mileage = $mileage;
                $vehicle->mileage_recorded_at = now();
                $vehicle->save();
            }
        }
    }

    private function bays(): void
    {
        foreach ([['Box 1', BayKind::Box], ['Elevador 1', BayKind::Lift]] as [$name, $kind]) {
            Bay::query()->firstOrCreate(['name' => $name], ['kind' => $kind]);
        }
    }
}
