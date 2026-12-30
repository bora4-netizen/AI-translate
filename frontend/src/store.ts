import { configureStore } from '@reduxjs/toolkit';
import { useDispatch } from 'react-redux';
import { useSelector } from 'react-redux';

export const store = configureStore({
  reducer: {
    // No slices needed for MVP; can add later
  },
});

export const useAppDispatch = () => useDispatch();
export const useAppSelector: <TSelected>(selector: (state: RootState) => TSelected) => TSelected = useSelector;

export type RootState = ReturnType<typeof store.getState>;
export type AppDispatch = typeof store.dispatch;
