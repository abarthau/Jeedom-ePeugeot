import os
import time
import unittest

os.environ['TZ'] = 'UTC'
if hasattr(time, 'tzset'):
    time.tzset()

import fakes  # noqa: F401  (chemin du démon)
import mapper

RECENT = {
    'updatedAt': '2027-01-01T10:00:00Z',
    'lastPosition': {'type': 'Feature', 'geometry': {'type': 'Point', 'coordinates': [-1.59, 47.27, 30]},
                     'properties': {'updatedAt': '2027-01-01T09:00:00Z', 'heading': 126}},
    'preconditionning': {'airConditioning': {'updatedAt': '2027-01-01T08:00:00Z', 'status': 'Disabled', 'programs': [
        {'enabled': True, 'slot': 2, 'recurrence': 'Daily', 'start': 'PT7H30M', 'occurence': {'day': ['Mon', 'Fri']}}]}},
    'energies': [{'type': 'Electric', 'level': 63, 'autonomy': 171, 'createdAt': '2027-01-01T10:00:00Z', 'extension': {'electric': {
        'battery': {'load': {'capacity': 46300, 'residual': 29169}, 'health': {'capacity': 97, 'resistance': 99}},
        'charging': {'plugged': True, 'status': 'InProgress', 'remainingTime': 'PT2H15M', 'chargingRate': 28,
                     'chargingMode': 'Slow', 'nextDelayedTime': 'PT22H30M', 'type': 'Partial'}}}}],
    'doorsState': {'lockedStates': ['CabinDoorsLocked', 'CargoDoorsUnlocked'],
                   'opening': [{'identifier': 'Driver', 'state': 'Closed'}, {'identifier': 'Trunk', 'state': 'Open'}]},
    'battery': {'voltage': 84, 'createdAt': '2027-01-01T10:00:00Z'},
    'kinetic': {'moving': False}, 'ignition': {'type': 'Stop'}, 'privacy': {'state': 'None'},
    'environment': {'air': {'temp': 6.5}, 'luminosity': {'day': True}},
    'odometer': {'mileage': 15234.5},
    'safety': {'beltStatus': [{'id': 'Driver', 'belt': 'Normal'}, {'id': 'Passenger', 'belt': 'Omission'}]},
}
# Ancien format, repris d'une vraie réponse publiée par psa_car_controller
OLD = {
    'energy': [{'updatedAt': '2021-09-14T20:39:06Z', 'type': 'Fuel', 'level': 0},
               {'updatedAt': '2022-03-26T11:02:54Z', 'type': 'Electric', 'level': 59, 'autonomy': 122,
                'charging': {'plugged': False, 'status': 'Disconnected', 'remainingTime': 'PT0S', 'chargingRate': 0,
                             'chargingMode': 'No', 'nextDelayedTime': 'PT22H31M'}}],
    'preconditionning': {'airConditioning': {'updatedAt': '2022-03-26T10:52:11Z', 'status': 'Disabled'}},
    'odometer': {'createdAt': None, 'mileage': 3196.5}, 'updatedAt': '2022-03-26T11:02:54Z'}


class MapperTest(unittest.TestCase):
    def test_recent_format(self):
        values, stamps = mapper.map_status(RECENT)
        expected = {
            'battery_level': 63, 'autonomy': 171, 'charging': 1, 'charging_status': 'En charge', 'plugged': 1,
            'charging_mode': 'Lente', 'charging_rate': 28, 'charging_remaining': 135, 'charge_start_time': '22:30',
            'battery_capacity': 46.3, 'battery_energy': 29.17, 'battery_soh': 97, 'battery_resistance': 99,
            'precond': 0, 'precond_programs': '07:30 lun ven', 'locked': 0, 'door_driver': 0, 'door_trunk': 1,
            'doors_open': 1, 'mileage': 15234.5, 'moving': 0, 'ignition': 0, 'position': '47.27,-1.59',
            'latitude': 47.27, 'longitude': -1.59, 'altitude': 30, 'heading': 126, 'outside_temp': 6.5,
            'battery_12v': 84, 'privacy': 0, 'belt_driver': 0, 'belt_passenger': 1,
        }
        self.assertEqual({k: values.get(k) for k in expected}, expected)
        self.assertEqual(values['charging_end'],
                         mapper.local(mapper.parse_date('2027-01-01T12:15:00Z')))
        self.assertEqual(stamps['precond'], mapper.parse_date('2027-01-01T08:00:00Z'))

    def test_old_format(self):
        values, _ = mapper.map_status(OLD)
        self.assertEqual((values['battery_level'], values['charging'], values['charging_end']), (59, 0, ''))
        self.assertNotIn('locked', values)
        self.assertNotIn('battery_soh', values)

    def test_damaged_answers(self):
        mapper.map_status({})
        mapper.map_status({'energies': None, 'lastPosition': {'geometry': {'coordinates': [None, None]}},
                           'doorsState': None, 'battery': None, 'odometer': {'mileage': None},
                           'preconditioning': {'airConditioning': {'programs': [None, {}]}}})
        self.assertEqual(mapper.parse_duration('PT90M'), 90)
        self.assertIsNone(mapper.parse_duration('n/a'))

    def test_programs_are_kept(self):
        programs = mapper.command_programs(RECENT, {})
        self.assertEqual(programs['program2'], {'day': [1, 0, 0, 0, 1, 0, 0], 'hour': 7, 'minute': 30, 'on': 1})
        self.assertEqual(programs['program1']['hour'], 34)
        live = {'program1': {'day': [0] * 7, 'hour': 6, 'minute': 5, 'on': 1}}
        event = {'precond_state': {'programs': live}}
        self.assertEqual(mapper.command_programs(RECENT, event)['program1']['hour'], 6)
        # La source la plus récente l'emporte : programme changé depuis dans l'application, ou dans la voiture
        self.assertEqual(mapper.command_programs(RECENT, event, 2, 1)['program1']['hour'], 34)
        self.assertEqual(mapper.command_programs(RECENT, event, 1, 2)['program1']['hour'], 6)
        self.assertEqual(mapper.read_programs(mapper.show_programs(programs)), programs)
        self.assertEqual(mapper.describe_slots(programs), '07:30 lun ven')
        self.assertTrue(mapper.programs_known(RECENT, {}) and mapper.programs_known({}, event) and not mapper.programs_known({}, {}))

    def test_event(self):
        values = mapper.map_event({'charging_state': {'hmi_state': 1, 'cable_detected': 0},
                                   'doors_state': {'doors_locking_state': 1, 'doors_opening_state': [0, 0, 0, 0, 1, 0, 0]},
                                   'precond_state': {'status': 1}})
        self.assertEqual((values['charging'], values['plugged'], values['locked'], values['door_trunk'],
                          values['doors_open'], values['precond']), (1, 1, 1, 1, 1, 1))
        self.assertNotIn('locked', mapper.map_event({'doors_state': {'doors_locking_state': 7}}))

    def test_charge_plan(self):
        def plan(**values):
            result = mapper.charge_plan(dict({'plugged': 1, 'charging': 0, 'charge_start_time': '22:30'}, **values))
            return result['charge_scheduled'], result['charge_plan']

        self.assertEqual(plan(charging_status='Arrêtée'), (1, 'Programmée à 22:30'))
        self.assertEqual(plan(charging_status='Arrêtée', charge_start_time='00:00'), (1, 'Programmée à 00:00'))
        self.assertEqual(plan(charging_status='Arrêtée', charge_start_time=None), (0, 'Branchée, départ non confirmé'))
        # L'heure est toujours donnée : elle ne prouve rien sans la prise ni l'attente
        self.assertEqual(plan(charging_status='Arrêtée', plugged=0), (0, 'Prise non branchée'))
        self.assertEqual(plan(charging_status='Inactive'), (0, 'Branchée, départ non confirmé'))
        self.assertEqual(plan(charging_status='Terminée'), (0, 'Charge terminée'))
        self.assertEqual(plan(charging_status='En échec'), (0, 'Charge en échec'))
        self.assertEqual(plan(charging_status='En charge', charging=1), (0, 'En charge'))
        self.assertEqual(mapper.charge_plan({}), {})

    def test_trip(self):
        values = mapper.map_trip({'distance': 30.04, 'duration': 1800, 'kinetic': {'avgSpeed': 16.7, 'maxSpeed': 110},
                                  'energyConsumptions': [{'type': 'Electric', 'consumption': 5400, 'avgConsumption': 18000}]})
        self.assertEqual(values, {'trip_distance': 30.0, 'trip_duration': 30, 'trip_avg_speed': 60,
                                  'trip_max_speed': 110, 'trip_energy': 5.4, 'trip_consumption': 18.0})


if __name__ == '__main__':
    unittest.main()
