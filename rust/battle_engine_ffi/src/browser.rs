use super::{process_battle_rounds, BattleInput};
use rand::{rngs::SmallRng, SeedableRng};
use std::cell::RefCell;

// 每个 Worker 独占一个实例。输入输出共用 Rust 管理的缓冲区，JS 每次调用后重新获取视图。
thread_local! {
    static BUFFER: RefCell<Vec<u8>> = const { RefCell::new(Vec::new()) };
}

#[no_mangle]
pub extern "C" fn buffer(size: usize) -> *mut u8 {
    BUFFER.with_borrow_mut(|bytes| {
        if size > 0 {
            bytes.resize(size, 0);
        }
        bytes.as_mut_ptr()
    })
}

#[no_mangle]
pub extern "C" fn simulate(low: u32, high: u32) -> usize {
    BUFFER.with_borrow_mut(|bytes| {
        let Ok(input) = serde_json::from_slice::<BattleInput>(bytes) else { return 0 };
        let mut rng = SmallRng::seed_from_u64((high as u64) << 32 | low as u64);
        let output = process_battle_rounds(input, &mut rng);
        bytes.clear();
        // 零回合表示原样存活。统计只需要末回合数量。
        let summary = output.rounds.last().map(|last| {
            (output.rounds.len(), &last.attacker_ships, &last.defender_ships)
        });
        if serde_json::to_writer(&mut *bytes, &summary).is_err() { return 0 }
        bytes.len()
    })
}
